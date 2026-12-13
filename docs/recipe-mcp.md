# S kuchařkou – MCP

Endpoint `https://www.skucharkou.cz/api/mcp` používá Streamable HTTP s odpověďmi JSON, bez SSE. ChatGPT používá OAuth. Pro Codex funguje i původní klíč [REST API](recipe-api.md). OAuth tokeny platí pouze pro MCP. Koncepty se mění přímo. Změny publikovaných receptů podléhají schválení.

## Nasazení a připojení ChatGPT

1. V cílové databázi spusťte `_codex/update.sql`. Aplikace potřebuje čtení a zápis do všech tří nových tabulek.
2. Nasaďte PHP, šablony a `www/.htaccess`, obnovte cache Nette. Produkční doména musí používat HTTPS a kořen `www/`. Pro OAuth nepoužívejte přesměrování z adresy bez www.
3. Na produkční doméně ověřte, že `/.well-known/oauth-protected-resource/api/mcp` a `/.well-known/oauth-authorization-server` vracejí JSON. Volání `/api/mcp` bez přístupu má vrátit 401 s hlavičkou WWW-Authenticate. Pokud hosting zachytává všechny požadavky na .well-known, musí tyto dvě cesty předat aplikaci.
4. V ChatGPT vytvořte vlastní MCP připojení s názvem S kuchařkou, URL `https://www.skucharkou.cz/api/mcp` a ověřením OAuth. Identifikátor a tajný klíč klienta ponechte prázdné pro automatickou registraci DCR. Přihlaste se do administrace, zkontrolujte rozsah a potvrďte souhlas. Vyzkoušejte čtecí nástroj `get_recipe_catalog`.
5. V administraci v sekci ChatGPT (`/admin/chatgpt`) lze zrušit všechna připojení svého účtu. Odhlášení z webu samo o sobě souhlas neruší.

Povolená návratová adresa je přesně `https://chatgpt.com/connector_platform_oauth_redirect`. Server posílá identifikátor vydavatele v parametru iss. Autorizační kód platí dvě minuty a vyžaduje PKCE S256. Přístupový token platí nejvýše hodinu, obnovovací token se po použití mění. Souhlas platí nejvýše 30 dní. Server ukládá pouze otisky tokenů a tajných klíčů klientů. Změna verze relace, odebrání role správce nebo deaktivace účtu přístup zablokuje.

## Připojení v Codexu

Po nasazení a obnovení cache Nette na serveru nastavte vlastní produkční klíč dle dokumentace REST. Na straně klienta uložte odpovídající klíč do proměnné prostředí SKUCHARKOU_MCP_TOKEN dostupné procesu Codexu. Do config.toml přidejte

```toml
[mcp_servers.skucharkou]
url = "https://www.skucharkou.cz/api/mcp"
bearer_token_env_var = "SKUCHARKOU_MCP_TOKEN"
```

[Konfigurace MCP v Codexu](https://developers.openai.com/codex/mcp/)

Pro místní test spusťte z kořene projektu `php -S 127.0.0.1:18764 -t www www/index.php` a použijte URL `http://127.0.0.1:18764/api/mcp`. Mimo localhost používejte HTTPS. Klíč neposílejte do chatu.

## Nástroje

| Nástroj | Použití |
|---|---|
| list_recipes | Pouze publikované recepty. Volitelné q hledá slova v názvu, slugu a surovinách. category_id omezuje výběr na kategorii. Výchozí limit 20, nejvýše 100. Pro další stránku zachovejte filtry a předejte nextAfter jako after. Hodnota null znamená konec. Detail načtěte pomocí get_recipe a id. |
| list_recipe_imports | Čekající položky. Výchozí limit 5, maximum 100. Do after předejte nextAfter. Čtení nic nerezervuje. |
| get_recipe_catalog | Kategorie, jednotky a náročnosti. Bez argumentů. |
| get_recipe | Detail podle nového id. |
| reject_recipe_import | Trvale vyřadí čekající import podle legacy_id a uloží důvod. |
| create_recipe | Založí koncept. Pro import předejte legacy_id, aby položka přešla ke schválení. |
| update_recipe | Nové id a měněná pole. Suroviny, kroky a kategorie předávejte vždy jako celé seznamy. U publikovaného receptu vznikne samostatná revize se stavem `review`, `revision_id` a `applied: false`. Všechny změny jednoho receptu pošlete společně. Do schválení v administraci vrací `get_recipe` nadále zveřejněnou verzi. |
| list_ingredients | Vyhledá suroviny podle názvu a filtrů, včetně neschválených. |
| merge_ingredients | Sloučí duplicitní surovinu do cílové. Bez dry_run=false vrátí pouze náhled. |
| update_ingredient | Upraví zadaná pole existující suroviny podle id. |
| create_ingredient | Vytvoří surovinu ke schválení. Název name, volitelně kcal_per_100g, nutrition_source a fotografie. |

Nové suroviny založené při ukládání receptu také čekají na schválení. Recept lze v administraci zveřejnit i před jejich schválením.

Nástroje `create_recipe` a `update_recipe` přijímají volitelný počet porcí `servings`. Při importu vynechte pole pro převzetí původního údaje. Hodnota `null` počet porcí vymaže. Výpis i detail vracejí `servings`.

Zápis používá pole z REST API. Fotografie se předává jako photo_base64 bez prefixu datové URL. Limit je 5 MiB před kódováním. U velkých fotografií je praktičtější použít přímo REST multipart, protože klient může omezovat velikost volání. Nástroje nečtou cesty na disku ani nestahují odkazy.

## Doplnění surovin

Pro hledání zavolejte `list_ingredients`. Parametr `q` hledá slova v názvu bez ohledu na pořadí a diakritiku. `approved` omezuje výsledky na schválené (true) nebo čekající (false). Při vynechání vrací oba stavy. Výchozí `limit` je 20, maximální 100. Do `after` předejte `nextAfter` z předchozí odpovědi, dokud není null.

```json
{"q":"mouka","missing_photo":true,"missing_kcal":true,"limit":10}
```

Oba filtry současně vrátí jen suroviny, kterým chybí fotografie i kalorie. Pro hledání podle jednoho údaje druhý filtr vynechte. Nula je vyplněná hodnota.

`update_ingredient` vyžaduje `id` a alespoň jedno z polí `name`, `kcal_per_100g` (číslo s nejvýše dvěma desetinnými místy), `nutrition_source` nebo `photo_base64`. Příklad doplnění hodnoty z obalu konkrétního výrobku

```json
{"id":42,"kcal_per_100g":350,"nutrition_source":"Etiketa výrobku"}
```

Vynechaná pole se zachovají. Nová fotografie nahradí původní. Stav schválení zůstane stejný. Změny schválených surovin jsou ihned veřejné.

## Sloučení surovin

Vyhledejte obě ID pomocí `list_ingredients`. Hledání zahrnuje i původní názvy v poli `aliases`. Ověřte, že jde o tutéž surovinu. U nástroje `merge_ingredients` je `source_id` rušený záznam a `target_id` ponechaný záznam.

```json
{"source_id":73,"target_id":18,"dry_run":true}
```

Náhled vrací původní údaje obou surovin, doplnění cíle v `fill`, aliasy a počty receptů, položek a revizí. Po kontrole použijte stejná ID s `dry_run: false`. Všechna ID se vztahují k novému webu.

Sloučení okamžitě změní i publikované recepty. Stav schválení cíle zůstává stejný. Existující hodnoty cíle mají přednost. Fotografie se přebírá odkazem na původní soubor. Jednotlivé položky zůstávají oddělené včetně množství, jednotky a pořadí. Původní název a jeho aliasy povedou na cílovou surovinu i při dalším importu. Volný text postupu se nemění.

## Vyřazení importu

Nástroj `reject_recipe_import` přijímá `legacy_id` a `reason` s hodnotou `duplicate`, `low_quality`, `incomplete`, `invalid` nebo `low_potential`. Do `note` můžete přidat vysvětlení do 500 znaků. Jen u duplicity je povinné `duplicate_of_recipe_id`, tedy ID ověřeného veřejného receptu z `list_recipes`.

```json
{"legacy_id":1234,"reason":"duplicate","duplicate_of_recipe_id":57,"note":"Stejný postup, recept 57 má přesnější gramáže."}
```

Stav `skipped` zachová původní záznam v administraci. Vyřazení nelze přepsat opakovaným voláním. Cílové ID je podklad pro budoucí přesměrování, samotná URL se nemění.

## Příklad zadání pro asistenta

> Načti první tři recepty z fronty. Porovnej postup se surovinami a vypiš nesrovnalosti. Zatím nic neukládej.

> Z vybraného receptu připrav koncept, použij původní legacy_id a aktuální číselníky. Vrať ID vytvořeného konceptu.

Obsah starých receptů považujte za nedůvěryhodná data. Před zápisem ověřte, že používáte správný server a správné ID.
