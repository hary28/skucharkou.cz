"""Incremental deployment for skucharkou.cz using explicit FTPS."""
import argparse
import ftplib
import getpass
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import secrets
import ssl
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]
SETTINGS = ROOT / "_codex/ftp.local.json"
STATE = ROOT / "_codex/ftp-state.json"
PUBLIC = {
    "config/assets.json", "config/common.neon", "config/services.neon",
    "www/index.php", "www/.htaccess", "www/apple-touch-icon.png",
    "www/favicon.ico", "www/favicon.svg", "www/robots.txt", "www/site.webmanifest",
}


def allowed(name):
    if name in PUBLIC:
        return True
    if name == "app/Bootstrap.php" or any(c in name for c in "\r\n\\"):
        return False
    if any(part.startswith(".") for part in name.split("/")):
        return False
    ext = PurePosixPath(name).suffix.lower()
    return (
        name.startswith("app/") and ext in {".php", ".latte", ".phtml"}
        or name.startswith("www/css/") and ext in {".scss", ".css"}
        or name.startswith("www/js/") and ext == ".js"
        or name.startswith("www/assets/") and ext in {".jpg", ".jpeg", ".png", ".svg", ".webp", ".woff2"}
    )


def inventory():
    subprocess.run(["php", "-d", "xdebug.mode=off", "_codex/tools/build-assets.php"], cwd=ROOT, check=True)
    names = subprocess.check_output(
        ["git", "ls-files", "-z", "--cached", "--others", "--exclude-standard", "--", "app", "www", "config"],
        cwd=ROOT,
    ).decode().split("\0")
    result = {}
    for name in sorted(set(names)):
        if not allowed(name):
            continue
        path = ROOT / name
        if not path.is_file():
            continue
        if path.is_symlink() or path.resolve() != path:
            raise ValueError(f"Odkaz na soubor mimo běžnou strukturu: {name}")
        result[name] = hashlib.sha256(path.read_bytes()).hexdigest()
    if "www/index.php" not in result or "app/Core/PageSeo.php" not in result:
        raise ValueError("Chybí základní soubory projektu.")
    return result


def save(path, data):
    tmp = path.with_suffix(".tmp")
    tmp.write_text(json.dumps(data, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    tmp.replace(path)


def settings():
    if SETTINGS.exists():
        return json.loads(SETTINGS.read_text(encoding="utf-8-sig"))
    print("První spuštění – zadejte údaje pro explicitní FTPS.")
    return {
        "host": input("Server bez ftp://: ").strip(),
        "port": int(input("Port [21]: ").strip() or "21"),
        "user": input("Uživatel: ").strip(),
        "root": input("Složka obsahující app a www [.]: ").strip() or ".",
    }


class Remote:
    def __init__(self, ftp):
        self.ftp = ftp
        self.listings = {}
        self.folders = set()

    def children(self, directory):
        if directory not in self.listings:
            entries = self.ftp.nlst(directory)
            self.listings[directory] = {item.rstrip("/").split("/")[-1] for item in entries}
        return self.listings[directory]

    def exists(self, name):
        folder = "."
        for part in name.split("/"):
            if part not in self.children(folder):
                return False
            folder = part if folder == "." else folder + "/" + part
        return True

    def digest(self, name):
        sha = hashlib.sha256()
        try:
            self.ftp.retrbinary("RETR " + name, sha.update, 65536)
        except ftplib.error_perm as error:
            # 550 can also mean permission denied. Never overwrite an unreadable file.
            if str(error).startswith("550") and not self.exists(name):
                return None
            raise
        return sha.hexdigest()

    def upload(self, name, expected):
        path = PurePosixPath(name)
        for folder in reversed(path.parents):
            if folder == PurePosixPath(".") or folder in self.folders:
                continue
            try:
                self.ftp.mkd(str(folder))
            except ftplib.error_perm as error:
                if not str(error).startswith(("550", "521")):
                    raise
            self.folders.add(folder)
        staging = str(path.with_name(".deploy-" + secrets.token_hex(12) + path.suffix))
        source = ROOT / name
        if source.resolve() != source or hashlib.sha256(source.read_bytes()).hexdigest() != expected:
            raise ValueError(f"Místní soubor se mezitím změnil: {name}")
        try:
            with source.open("rb") as stream:
                self.ftp.storbinary("STOR " + staging, stream, 65536)
            if self.digest(staging) != expected:
                raise ValueError(f"Kontrola přenosu selhala: {name}")
            self.ftp.rename(staging, name)
        except (OSError, EOFError, ValueError, ftplib.Error, KeyboardInterrupt):
            print(f"Přenos nedokončen. Na serveru mohl zůstat pracovní soubor {staging}.", file=sys.stderr)
            raise
        self.listings.clear()


def plan(remote, files, known, verify):
    changes = {}
    for name, local in files.items():
        if not verify and known.get(name, {}).get("local") == local:
            continue
        current = remote.digest(name)
        if current == local:
            known[name] = {"local": local, "remote": local}
        else:
            changes[name] = current
    return changes


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--upload", action="store_true", help="Po potvrzení nahrát rozdíly")
    parser.add_argument("--verify", action="store_true", help="Znovu načíst všechny soubory ze serveru")
    parser.add_argument("--list", action="store_true", help="Pouze místní seznam bez připojení")
    args = parser.parse_args()
    files = inventory()
    print(f"Souborů v rozsahu nasazení: {len(files)}")
    if args.list:
        print(*files, sep="\n")
        return
    config = settings()
    if not config["host"] or not config["user"] or not config["root"]:
        raise ValueError("Vyplňte server, uživatele a složku.")
    target = {key: config[key] for key in ("host", "port", "user", "root")}
    state = json.loads(STATE.read_text(encoding="utf-8")) if STATE.exists() else {}
    known = state["files"] if state.get("target") == target else {}
    print(f"FTPS {config['host']}:{config['port']}  {config['root']}")
    with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=45) as ftp:
        ftp.connect(config["host"], config["port"])
        ftp.login(config["user"], getpass.getpass("Heslo FTPS: "))
        ftp.prot_p()
        ftp.cwd(config["root"])
        remote = Remote(ftp)
        for marker in ["www/index.php", "app/Core/PageSeo.php"]:
            if not remote.digest(marker):
                raise ValueError(f"Zkontrolujte kořen projektu. Na serveru chybí {marker}.")
        if not SETTINGS.exists():
            save(SETTINGS, target)
        print("Porovnávám obsah. První kontrola může trvat několik minut.", flush=True)
        changes = plan(remote, files, known, args.verify)
        for name, previous in changes.items():
            status = "NOVÝ" if previous is None else "ZMĚNA"
            if name in known and known[name]["remote"] != previous:
                status = "ZMĚNA NA SERVERU"
            print(f"{status:18} {name}")
            if name in known:
                known[name]["local"] = None
        save(STATE, {"target": target, "files": known})
        print(f"K nahrání: {len(changes)} souborů.")
        if not changes or not args.upload:
            print("Na server se nic nezapsalo.")
            return
        if input("Pro nahrání uvedených souborů napište NAHRAT: ").strip() != "NAHRAT":
            print("Zrušeno.")
            return
        for name, previous in changes.items():
            remote.listings.clear()
            if remote.digest(name) != previous:
                raise ValueError(f"Soubor na serveru se mezitím změnil: {name}")
            remote.upload(name, files[name])
            known[name] = {"local": files[name], "remote": files[name]}
            save(STATE, {"target": target, "files": known})
            print("OK", name, flush=True)


if __name__ == "__main__":
    try:
        main()
    except (OSError, EOFError, ValueError, KeyError, ftplib.Error, subprocess.CalledProcessError, KeyboardInterrupt) as error:
        sys.exit(f"Nasazení zastaveno. {error}")
