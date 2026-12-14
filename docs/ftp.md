# Nasazení změn přes FTPS

Z kořene projektu v PowerShellu spusťte `.\_codex\tools\ftp.cmd --upload`. Skript potřebuje Git, PHP s nainstalovanými závislostmi projektu a Python 3.10 nebo novější. Na tomto počítači používá Python dodávaný s Codexem. Na jiných počítačích hledá příkaz python.

Při prvním spuštění zadejte název FTPS serveru odpovídající certifikátu, port (obvykle 21), uživatele a cestu ke složce, ve které vedle sebe leží app a www. Pro výchozí složku použijte tečku. Spojení používá explicitní TLS a pasivní přenos. Přístupové údaje bez hesla se po ověření složky uloží do `_codex/ftp.local.json`. Heslo zadejte při každém spojení do terminálu.

| Parametr | Výsledek |
| --- | --- |
| --list | Místní sestavení a seznam souborů bez připojení |
| bez parametrů | Náhled rozdílů bez zápisu na server |
| --upload | Náhled a po zadání NAHRAT přenos všech uvedených změn |
| --verify | Úplná kontrola obsahu, lze kombinovat s --upload |

První běh stáhne pro porovnání obsah každého zahrnutého souboru. Další běhy využijí lokální otisky SHA-256 v `_codex/ftp-state.json`. Po ruční úpravě serveru nebo nasazení z jiného počítače použijte --verify. Při hlášení ZMĚNA NA SERVERU si nejdřív zkontrolujte rozdíly. Potvrzení NAHRAT přepíše i tyto soubory.

Nasazují se vybrané typy souborů v app a www a sdílené konfigurace. Zahrnuty jsou i nové soubory mimo commit, pokud nejsou ignorované Gitem. Zkontrolujte seznam před potvrzením. Vynechává se lokálně upravený app/Bootstrap.php, lokální konfigurace, klíče, www/data, private, temp, log, vendor i SQL. Závislosti a databázi aktualizujte samostatně podle potřeby.

Každý přenos používá pracovní soubor ve stejné složce, kontrolu SHA-256 a přejmenování. Server musí podporovat nahrazení přejmenováním. Při chybě může zůstat pracovní soubor s náhodným názvem .deploy-… a již dokončené změny zůstávají nasazené. Po vyřešení chyby příkaz zopakujte. Skript nemaže soubory, které byly lokálně odebrány.
