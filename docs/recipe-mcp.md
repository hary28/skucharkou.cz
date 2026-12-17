# S kuchařkou – MCP

Endpoint `https://www.skucharkou.cz/api/mcp` používá Streamable HTTP s odpověďmi JSON, bez SSE. ChatGPT používá OAuth. Pro Codex funguje i původní klíč [REST API](recipe-api.md). OAuth tokeny platí pouze pro MCP. Koncepty se mění přímo. Změny publikovaných receptů podléhají schválení. Změny publikovaných článků se projeví ihned.

## Nasazení a připojení ChatGPT

1. V cílové databázi spusťte `_codex/update.sql`. Aplikace potřebuje čtení a zápis do všech tří nových tabulek.
2. Nasaďte PHP, šablony a `www/.htaccess`, obnovte cache Nette. Produkční doména musí používat HTTPS a kořen `www/`. Pro OAuth nepoužívejte přesměrování z adresy bez www.
3. Na produkční doméně ověřte, že `/.well-known/oauth-protected-resource/api/mcp` a `/.well-known/oauth-authorization-server` vracejí JSON. Volání `/api/mcp` bez přístupu má vrátit 401 s hlavičkou WWW-Authenticate. Pokud hosting zachytává všechny požadavky na .well-known, musí tyto dvě cesty předat aplikaci.
4. V ChatGPT vytvořte vlastní MCP připojení s názvem S kuchařkou, URL `https://www.skucharkou.cz/api/mcp` a ověřením OAuth. Identifikátor a tajný klíč klienta ponechte prázdné pro automatickou registraci DCR. Přihlaste se do administrace, zkontrolujte rozsah a potvrďte souhlas. Vyzkoušejte čtecí nástroj `get_recipe_catalog`.
5. V administraci v sekci ChatGPT (`/admin/chatgpt`) lze zrušit všechna připojení svého účtu. Odhlášení z webu samo o sobě souhlas neruší.

Při registraci klienta se používá adresa `https://chatgpt.com/connector_platform_oauth_redirect`. Při autorizaci a výměně kódu server přijímá i přesnou variantu s `?windowId=1` pro IDE, včetně dvojího zakódování oddělovačů v požadavku. Kód je vázaný na zvolenou variantu. Server posílá identifikátor vydavatele v parametru iss. Autorizační kód platí dvě minuty a vyžaduje PKCE S256. Nově vydaný přístupový token platí 24 hodin (`expires_in=86400`). Dříve vydané tokeny si ponechají původní platnost až do obnovy. Server vydává obnovovací token i bez volitelného rozsahu `offline_access`. Při každé obnově přes POST `/oauth/token` s `grant_type=refresh_token` se oba tokeny vymění a začíná nová 90denní lhůta. Stávající připojení přejdou na tuto lhůtu při první úspěšné obnově. Obnovy jednoho připojení provádějte postupně a vždy uložte nový pár. Opakované použití starého obnovovacího tokenu zruší celé dotčené připojení. Ostatní připojení stejného účtu zůstanou aktivní. Server ukládá pouze otisky tokenů a tajných klíčů klientů. Registrace klientů a připojení zůstávají v databázi i po vyčištění cache a ukončení PHP session. Změna verze relace, odebrání role správce nebo deaktivace účtu přístup zablokuje.

Soubor `log/oauth.log` vznikne při prvním zápisu mimo veřejnou složku `www`. Časy jsou v UTC. Pole `grant` identifikuje konkrétní souhlas napříč rotacemi, pokud jej lze dohledat. Číslo není token. Při odmítnutí požadavku MCP hledejte `mcp.oauth.access`. Hodnota `access_expired` označuje vypršelý přístupový token, `grant_expired` konec platnosti připojení, `account_changed` změnu oprávnění nebo verze relace a `unknown_token` neznámý, nahrazený nebo odvolaný token. `missing_header` se objeví i při běžném úvodním dotazu bez ověření. `invalid_header` označuje nesprávný formát. Po souhlasu hledejte `mcp.oauth.approve` a při výměně kódu `mcp.oauth.exchange`. Při odpojení hledejte v témže souboru `mcp.oauth.refresh result=` s hodnotou `success`, `invalid_client`, `invalid_scope`, `invalid_grant` nebo `server_error`. Zápis `mcp.oauth.replay action=grant_revoked` označuje opakované použití tokenu. Pokud záznam chybí, ověřte v přístupovém logu, zda dorazil POST na `/oauth/token`. Nelogujte tělo ani autorizační hlavičku. Test `php _codex/tools/test-article-mcp.php` simuluje expiraci a rotaci na dočasných tabulkách.

### Přístup ke článkům od verze 1.4.0

Před nasazením verze 1.6.0 importujte celý `_codex/update.sql` včetně části 027, poté nasaďte aplikaci a obnovte cache Nette. Web potřebuje zápis do `www/data/articles/` a `www/data/article-inline/`. Rozsah `recipes` pokrývá recepty, importy a suroviny. Rozsah `articles` povoluje správu článků včetně publikování a trvalého smazání. Klient může požádat o jeden rozsah nebo oba. Pokud rozsah vynechá, obrazovka souhlasu nabídne oba.

Od verze 1.6.1 vrací `tools/list` každému ověřenému připojení stejných 16 popisů nástrojů. Při každém volání server zvlášť kontroluje oprávnění. Pokud rozsah chybí, vrátí `isError` a výzvu OAuth v `_meta["mcp/www_authenticate"]` s chybou `insufficient_scope`. Operaci neprovede. Dříve vydaným tokenům zůstávají původní oprávnění i po obnovení tokenu. Samostatný klíč API umožňuje přes MCP obě skupiny nástrojů.

### Když ChatGPT zná pokyny k článkům, ale nenabízí jejich nástroje

1. Při přechodu z verze 1.6.0 na 1.6.1 stačí nasadit `app/Modules/Api/Recipes/RecipeMcpServer.php`. Databáze se nemění.
2. V detailu vlastního připojení v ChatGPT vyberte **Refresh** a zkontrolujte přítomnost `list_articles` a `create_article`. Otevřete novou konverzaci.
3. Vyzkoušejte `list_articles` s parametrem `limit` nastaveným na 1. Pokud ChatGPT vyžádá nový souhlas, zkontrolujte na skucharkou.cz, že obrazovka nabízí správu článků i receptů. Souhlas se správou článků zahrnuje i zveřejnění a trvalé smazání.
4. Pokud se výzva neobjeví a oprávnění chybí, odpojte a znovu připojte dané připojení přes OAuth. Pro obě skupiny nástrojů použijte `recipes articles`. Po udělení souhlasu obnovte seznam a ověřte `list_articles` v nové konverzaci. Odvolání všech připojení v administraci není potřeba.

Podrobnosti popisuje OpenAI v návodech k [obnovení nástrojů](https://developers.openai.com/plugins/deploy/connect-chatgpt#refresh-metadata) a [vyžádání oprávnění](https://developers.openai.com/plugins/build/auth#triggering-authentication-ui).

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
| list_articles | Vyhledá koncepty i publikované články. Podporuje q, tag, published, limit a after. |
| get_article | Načte celý text, stav, cestu na webu a propojení s receptem podle id článku. |
| create_article | Vytvoří článek z title a body_html nebo body. Výchozí stav je koncept. |
| update_article | Upraví jen předaná pole článku podle id, včetně stavu publikace a vazby na recept. |
| delete_article | Vrátí náhled smazání. Teprve dry_run=false článek trvale odstraní. |
| list_recipes | Pouze publikované recepty. Volitelné q hledá slova v názvu, slugu a surovinách. category_id omezuje výběr na kategorii. Výchozí limit 20, nejvýše 100. Pro další stránku zachovejte filtry a předejte nextAfter jako after. Hodnota null znamená konec. Detail načtěte pomocí get_recipe a id. |
| list_recipe_imports | Čekající položky. Výchozí limit 5, maximum 100. Do after předejte nextAfter. Čtení nic nerezervuje. |
| get_recipe_catalog | Kategorie, jednotky a náročnosti. Bez argumentů. |
| get_recipe | Detail podle nového id včetně odhadu výživových hodnot v nutrition. |
| reject_recipe_import | Trvale vyřadí čekající import podle legacy_id a uloží důvod. |
| create_recipe | Založí koncept. Pro import předejte legacy_id, aby položka přešla ke schválení. |
| update_recipe | Nové id a měněná pole. Suroviny, kroky a kategorie předávejte vždy jako celé seznamy. U publikovaného receptu vznikne samostatná revize se stavem `review`, `revision_id` a `applied: false`. Všechny změny jednoho receptu pošlete společně. Do schválení v administraci vrací `get_recipe` nadále zveřejněnou verzi. |
| list_ingredients | Vyhledá suroviny podle názvu a filtrů, včetně neschválených. |
| merge_ingredients | Sloučí duplicitní surovinu do cílové. Bez dry_run=false vrátí pouze náhled. |
| update_ingredient | Upraví zadaná pole existující suroviny podle id. |
| create_ingredient | Vytvoří surovinu ke schválení. Vyžaduje name, volitelně přijímá výživové hodnoty, jejich zdroje, grams_per_piece a fotografii. |

Nové suroviny založené při ukládání receptu také čekají na schválení. Recept lze v administraci zveřejnit i před jejich schválením.

Nástroje `create_recipe` a `update_recipe` přijímají volitelný počet porcí `servings`. Při importu vynechte pole pro převzetí původního údaje. Hodnota `null` počet porcí vymaže. Výpis i detail vracejí `servings`.

Zápis používá pole z REST API. Fotografie se předává jako photo_base64 bez prefixu datové URL. Limit je 5 MiB před kódováním. U velkých fotografií je praktičtější použít přímo REST multipart, protože klient může omezovat velikost volání. Nástroje nečtou cesty na disku ani nestahují odkazy.

## Správa článků

`list_articles` hledá všechna slova z `q` v nadpisu, adrese, perexu, textu a slugu prvního doporučeného receptu. Parametr `tag` omezuje výběr na jeden štítek. S `published: false` vrátí jen koncepty, s `published: true` zveřejněné i naplánované články. Stránka má ve výchozím stavu 20 článků, nejvýše 100. Pro pokračování zachovejte filtry a předejte `nextAfter` jako `after`. Hodnota `null` znamená konec seznamu.

Od verze 1.7.0 vyžadují články migraci 028 v `_codex/update.sql`. Pole `seo_title` (200 znaků) a `meta_description` (320 znaků) přepisují automatické hodnoty. Prázdný řetězec obnoví automatické vyplnění. Vizitku autora tvoří `author_name` (120 znaků), `author_bio` (1000 znaků) a `author_url` (HTTPS, 500 znaků). Medailonek a odkaz vyžadují jméno. Profil se ukládá u každého článku zvlášť.

Samostatnou fotografii pro sdílení předejte jako `share_photo_base64` bez prefixu (do 5 MiB). Server ji ořízne ze středu na 1200 × 630 px. Popis patří do `share_alt`, obrázek odebere `remove_share_photo` nastavené na true. Při překročení limitu celého požadavku rozdělte fotografie do samostatných úprav. Výstup detailu obsahuje `share_path` a automaticky evidované `modified_at`. Úpravy SEO a sdílecí fotky čas obsahové změny neposouvají.

Pro založení konceptu zavolejte `create_article`. Vyžaduje nadpis `title` do 200 znaků a buď formátovaný `body_html`, nebo prostý text `body`. Délka čistého textu je omezená na 100 000 znaků. V `body_html` (do 240 000 bajtů) a volitelném perexu `perex_html` (do 32 000 bajtů) můžete použít odstavce, zalomení, nadpisy h2 a h3, tučné písmo, kurzívu, podtržení, přeškrtnutí a seznamy. Server HTML čistí. Při úpravě zachovejte formátování z `get_article` a posílejte pouze měněná pole.

```json
{
  "title": "Jak připravit těsto",
  "slug": "priprava-testa",
  "perex_html": "<p>Ukážeme si, kdy nechat těsto <strong>odpočinout</strong>.</p>",
  "body_html": "<h2>Příprava</h2><p>Suroviny předem odvažte.</p>",
  "tags": ["Pečení", "Těsto"],
  "recipe_ids": [57, 81],
  "related_ids": [12, 21]
}
```

Volitelný `slug` může mít až 160 malých písmen bez diakritiky, číslic a pomlček. Při prázdné hodnotě se adresa odvodí z nadpisu. URL má tvar /clanek/slug. Při shodě automatické adresy se přidá -2, -3 atd. Vlastní slug musí být volný. Při úpravě bez pole slug zůstává adresa stejná. Původní adresy se přesměrují na aktuální.

V `recipe_ids` uveďte v požadovaném pořadí nejvýše 50 různých ID z `list_recipes`. Pole nahrazuje celý seznam, `[]` ho vyprázdní. Starší parametry `recipe_id` a `recipe_slug` fungují pro přiřazení jednoho receptu, případně `null` pro zrušení všech vazeb. Použijte jen jeden ze tří parametrů. Detail vrací ID v `recipe_ids` a názvy, slugy a stav v `recommendations`. Na webu se zobrazí jen publikované recepty.

Vlastní obrázek předejte v `photo_base64` (JPG, PNG nebo WebP do 5 MiB a 16 megapixelů), jeho popis v `image_alt`. Nahraná fotka nahradí předchozí. Přes `update_article` s `remove_photo: true` vlastní obrázek odeberete. Článek bez vlastního obrázku použije fotografii prvního doporučeného receptu, pokud je veřejný.

### Obrázky v textu

Do `body_html` vkládejte obrázky jako `<img src="data:image/webp;base64,..." alt="Popis obrázku">` s úplnými daty JPG, PNG nebo WebP. Nejvýše 20 nových obrázků v jednom zápisu. Vstupní HTML včetně dat obrázků může mít nejvýše 5 500 000 bajtů a celý požadavek MCP nejvýše 7 600 000 bajtů. Po uložení se v `get_article` objeví místní cesty. Při další úpravě je zachovejte. Odebráním značky z textu se odstraní i příslušný soubor, pokud se jinde v článku nepoužívá. Vzdálené adresy ani obrázky z jiného článku nelze vložit odkazem.

### Štítky a doporučení

Pole `tags` přijímá nejvýše 20 názvů, každý do 60 znaků. Pole `related_ids` obsahuje až 12 různých ID jiných článků v pořadí, které se má objevit na webu. Obě pole nahrazují celý příslušný seznam. Pokud vynecháte pole při úpravě, jeho obsah zůstane zachovaný. Prázdné `related_ids` zapne automatický výběr až tří článků podle společných štítků. Návštěvníci vidí jen veřejné články.

### Datum vydání a čtenost

Pomocí `get_article` ověřte text a ID. Pro vydání k určenému datu použijte `published: true` a `publish_at` ve formátu `2027-03-15T08:30` v časovém pásmu Europe/Prague. U konceptu s `published: false` se datum pouze uloží. Články bez známého původního data zůstanou bez data, dokud ho nedoplníte.

Stav `status` může být `draft`, `scheduled` nebo `published`. Web vyhodnocuje dostupnost při každém požadavku. Při změně data již veřejného článku na budoucí čas se článek dočasně skryje. Pro okamžité vydání naplánovaného článku použijte `update_article`.

```json
{"id":42,"published":true,"publish_at":null}
```

Stejným voláním s `published: false` článek stáhnete z webu. Pole `body_html` nebo `body` nahrazuje celý text. Prázdný řetězec v `perex_html` odstraní perex. U veřejného článku vrací `path` aktuální cestu na webu. U konceptu je `path` prázdné (`null`).

Pole `views` udává počet veřejných zobrazení detailu. Detail navíc vrací `views_30_days` za dnešek a 29 předchozích kalendářních dnů v Praze. Počítají se i opakovaná zobrazení. Přístupy správců a přesměrování se nezapočítají.

Administrace ukládá rozepsané změny včetně vybraných obrázků do IndexedDB v daném prohlížeči podle účtu a článku. Pro nový článek je k dispozici jedna rozpracovaná kopie na účet. Po návratu ji můžete obnovit nebo zahodit. Do databáze webu a MCP se změny dostanou až po ručním uložení.

Před smazáním ověřte náhled přes `delete_article` s `{"id":42}`. Po potvrzení zavolejte stejný nástroj s `{"id":42,"dry_run":false}`. Smazání je nevratné. Propojený recept zůstane zachovaný.

Lokální integrační test `php _codex/tools/test-article-mcp.php` používá Nette Tester a dočasné tabulky MySQL. Prověřuje oprávnění, nástroje i viditelnost článků na webu.

## Doplnění surovin

Pro hledání zavolejte `list_ingredients`. Parametr `q` hledá slova v názvu bez ohledu na pořadí a diakritiku. `approved` omezuje výsledky na schválené (true) nebo čekající (false). Při vynechání vrací oba stavy. Výchozí `limit` je 20, maximální 100. Do `after` předejte `nextAfter` z předchozí odpovědi, dokud není null.

```json
{"q":"mouka","missing_photo":true,"missing_kcal":true,"limit":10}
```

Oba filtry současně vrátí jen suroviny, kterým chybí fotografie i kalorie. Pro hledání podle jednoho údaje druhý filtr vynechte. Nula je vyplněná hodnota.

`update_ingredient` vyžaduje `id` a alespoň jednu změnu. Můžete upravit název, fotografii, výživové hodnoty, jejich zdroje nebo hmotnost kusu. Příklad doplnění hodnoty z obalu konkrétního výrobku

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

## Výživové hodnoty

V get_recipe obsahuje nutrition hodnoty kcal_total za původní dávku a kcal_per_serving za porci. Pokud není znám počet porcí nebo jde o celou várku, kcal_per_serving je null. Pole is_manual označuje vlastní energii z administrace. Pole missing udává počet položek bez podkladů pro energii, estimated počet odhadů gramáže a unspecified počet položek bez množství.

Od migrace 033 se energie a každá živina sčítají samostatně ze známých údajů. Když pro danou hodnotu nelze započítat žádnou položku, zůstane null. Nula je platný údaj. Při `is_partial = 1` uvádějte výsledek jako orientační a upozorněte, že část údajů chybí. Ručně zadaná energie má přednost.

`grams_per_piece` udává odhad hmotnosti jedlé části jednoho kusu v gramech. Například `update_ingredient` s `{"id":42,"grams_per_piece":55}` nastaví pro 2 ks výpočtovou hmotnost 110 g ve všech receptech. Množství v receptu se nezmění. Pole lze zadat i při založení suroviny a číst přes `list_ingredients`. Zadejte kladné číslo s nejvýše třemi desetinnými místy. Vynechání pole ponechá odhad beze změny, explicitní null jej odstraní.

protein, fat, carbs a fiber jsou gramy za celý recept. nutrients obsahuje zaokrouhlené hodnoty za jednu porci, při portions rovném null za celou dávku. Změny surovin se projeví automaticky.

list_ingredients, create_ingredient a update_ingredient podporují protein_per_100g, fat_per_100g, carbs_per_100g a fiber_per_100g v gramech na 100 g (0 až 100, nejvýše dvě desetinná místa) a macro_source pro původ hodnot. Sacharidy zadávejte bez vlákniny. Neznámé hodnoty vynechte. Při nasazení vyžaduje migrace 029 oprávnění k vytvoření a nahrazení SQL pohledů.
