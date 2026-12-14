"""Offline test of the FTPS deployment flow. No network or real credentials."""
import ftplib
import hashlib
import importlib.util
import io
from contextlib import redirect_stdout, redirect_stderr
from pathlib import Path
import secrets
import shutil
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location("deploy", Path(__file__).with_name("deploy-ftp.py"))
deploy = importlib.util.module_from_spec(spec)
spec.loader.exec_module(deploy)


class FakeFTP:
    interrupted = False

    def __init__(self):
        self.data = {"www/index.php": b"same", "app/Core/PageSeo.php": b"old!"}
        self.writes = []

    def retrbinary(self, command, callback, size):
        name = command.removeprefix("RETR ")
        if name not in self.data:
            raise ftplib.error_perm("550 Missing")
        callback(self.data[name])

    def nlst(self, directory):
        prefix = "" if directory == "." else directory + "/"
        return [s[len(prefix):].split("/")[0] for s in self.data if s.startswith(prefix)]

    def mkd(self, folder):
        pass

    def storbinary(self, command, stream, size):
        name = command.removeprefix("STOR ")
        self.data[name] = stream.read()
        if self.interrupted:
            raise ConnectionResetError("Interrupted")

    def rename(self, source, target):
        self.data[target] = self.data.pop(source)
        self.writes.append(target)


class DeployTest(unittest.TestCase):
    def setUp(self):
        deploy.ROOT = Path(__file__).resolve().parents[2] / "temp" / ("ftp-test-" + secrets.token_hex(8))
        deploy.ROOT.mkdir()
        self.addCleanup(shutil.rmtree, deploy.ROOT)
        deploy.STATE = deploy.ROOT / "state.json"
        deploy.SETTINGS = deploy.ROOT / "settings.json"
        self.ftp = FakeFTP()
        self.changed = "app/Core/PageSeo.php"
        self.new = "app/New/example.latte"
        self.files = {}
        for file, data in {"www/index.php": b"same", self.changed: b"edit", self.new: b"new"}.items():
            path = deploy.ROOT / file
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(data)
            self.files[file] = hashlib.sha256(data).hexdigest()

    def run_deploy(self, *args, confirm=lambda prompt: "NAHRAT"):
        with patch.object(deploy, "inventory", return_value=self.files), \
                patch.object(deploy, "settings", return_value=dict(host="test", port=21, user="user", root="/")), \
                patch("sys.argv", ["deploy", *args]), patch("getpass.getpass", return_value="secret"), \
                patch("builtins.input", side_effect=confirm), patch("ftplib.FTP_TLS") as client, \
                redirect_stdout(io.StringIO()), redirect_stderr(io.StringIO()):
            ftp = client.return_value.__enter__.return_value
            for method in ["retrbinary", "nlst", "mkd", "storbinary", "rename"]:
                setattr(ftp, method, getattr(self.ftp, method))
            deploy.main()
            ftp.prot_p.assert_called_once()

    def test_incremental(self):
        self.run_deploy()
        self.run_deploy("--upload", confirm=lambda prompt: "")
        self.assertEqual(self.ftp.writes, [])
        self.run_deploy("--upload")
        self.assertEqual(self.ftp.writes, [self.changed, self.new])
        self.ftp.writes.clear()
        self.run_deploy("--upload")
        self.assertEqual(self.ftp.writes, [])
        self.ftp.data[self.changed] = b"server"
        self.run_deploy("--verify", "--upload")
        self.assertEqual(self.ftp.writes, [self.changed])
        self.assertNotIn("secret", deploy.SETTINGS.read_text())

    def test_interruption(self):
        self.ftp.interrupted = True
        with self.assertRaises(ConnectionResetError):
            self.run_deploy("--upload")
        self.assertEqual(self.ftp.data[self.changed], b"old!")

    def test_remote_change(self):
        def confirm(prompt):
            self.ftp.data[self.changed] = b"server"
            return "NAHRAT"
        with self.assertRaises(ValueError):
            self.run_deploy("--upload", confirm=confirm)
        self.assertEqual(self.ftp.data[self.changed], b"server")

    def test_exclusions(self):
        for path in ["www/data/a.svg", "app/Bootstrap.php", "config/local.neon", "config/recipe-api.key",
                     "private/adminer.php", "vendor/a.php", "www/other.php", "_codex/update.sql", "app/../x.php"]:
            self.assertFalse(deploy.allowed(path), path)


if __name__ == "__main__":
    unittest.main()
