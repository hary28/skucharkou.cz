# REST API pro recepty

Základní cesta je `/api/v1`. Na serveru používejte HTTPS. Klíč patří pouze na server a do důvěryhodného importního nástroje. Změny publikovaných receptů vyžadují schválení v administraci. Do JavaScriptu webu ho nevkládejte.

Nastavte proměnnou prostředí PHP `RECIPE_API_TOKEN` nebo uložte samostatný klíč do `config/recipe-api.key` mimo veřejný adresář www. Proměnná má přednost. Klíč generujte pomocí `bin2hex(random_bytes(32))`. Minimum je 32 znaků. Bez konfigurace API vrací 503. Lokální klíč se neverzuje. Na serveru po nasazení obnovte cache Nette a ověřte předávání hlavičky Authorization. Databáze vyžaduje migraci `_codex/tools/sql/017-recipe-imports.sql` pro frontu.

Každý požadavek vyžaduje hlavičku `Authorization: Bearer <klíč>`. Odpovědi jsou JSON.

## Načtení fronty

```http
GET /api/v1/imports?limit=20&after=0
Authorization: Bearer <klíč>
```

Odpověď obsahuje `items` a `nextAfter`. Další stránku získáte předáním hodnoty nextAfter do after. Hodnota null znamená konec. Limit je 1 až 100. Vrací se pouze nepřiřazené položky ve stavu pending podle rostoucího legacy_id. Čtení položky nerezervuje. Při souběhu může stejný recept získat více pracovníků. Vytvoření druhého konceptu pro stejné legacy_id skončí 409.

Původní `ingredients` a `procedure_text` jsou volný text. Původní `category_ids` nejsou ID nových kategorií. Sedm sekcí s pravidly přiřazení, kategorie, aktivní jednotky a náročnosti vrací `GET /api/v1/catalog`.

## Výběr kategorií

Použijte aktuální ID z katalogu. Pole `sections` obsahuje název, kód a pravidlo každé sekce. V `categories` odpovídá `section_code` kódu sekce. Položka s `parent_id` je podkategorie. Vyberte jeden hlavní druh ze sekce main nebo některou z jeho podkategorií. Uložením podkategorie se doplní rodič. Dvě různé hlavní větve nelze kombinovat. Koncept může čekat na doplnění hlavního druhu, publikace jej vyžaduje.

Doplňte odpovídající položky meal, ingredient, method, cuisine, diet a occasion. Původní kategorie z archivu berte pouze jako vodítko. Neověřená dietní zařazení vynechte.

## Vytvoření konceptu

`POST /api/v1/recipes` s Content-Type application/json. Příklad samostatného konceptu bez vazby na starý web

```json
{
  "title": "Jogurt s borůvkami",
  "minutes": 5,
  "servings": 2,
  "difficulty": "easy",
  "description": "Rychlá ovocná snídaně.",
  "categories": [6, 1],
  "ingredients": [
    {"name": "bílý jogurt", "quantity": 150, "unit": "g"},
    {"name": "borůvky", "quantity": 50, "unit": "g"}
  ],
  "instructions": ["Omyjte borůvky.", "Jogurt rozdělte do misek a přidejte borůvky."]
}
```

Při importu přidejte do objektu číselné `legacy_id` z fronty. Po úspěchu se uloží odkaz na nový recept a stav review (Ke schválení). Publikaci provádí redaktor v administraci. Odpověď 201 obsahuje detail včetně nového id. Pro další změny používejte toto nové id.

Povinná pole jsou title (do 200 znaků), minutes (1–65535), ingredients (1–200 položek) a instructions. Volitelný slug se odvodí z názvu. Difficulty je easy, medium, hard nebo null. Postup může být i seznam sekcí ve tvaru `[{"title":"Těsto","steps":["Smíchejte suroviny."]}]`. Popis a kroky procházejí stejnou sanitizací HTML jako v administraci.

Název suroviny se páruje s katalogem. Nový název založí surovinu. Množství a jednotku lze vynechat. Jednotka musí odpovídat kódu z katalogu. Zadané seznamy nahrazují celý příslušný seznam.

## Čtení a úpravy

- `GET /api/v1/recipes/123` vrátí detail včetně fotografií v pořadí galerie.
- `PATCH /api/v1/recipes/123` přijímá jen měněná pole, např. `{"minutes":25}`. Slug se při úpravě názvu nemění automaticky. Stav publikace nelze měnit. U publikovaného receptu vrací PATCH i POST s fotografií HTTP 202 a objekt s poli `id`, `revision_id`, `status: "review"`, `applied: false` a `message`. Každé volání vytváří samostatný návrh proti aktuálně zveřejněné verzi. Všechny související úpravy pošlete společně.

Před nasazením spusťte `_codex/update.sql` a obnovte cache Nette. Revize schvalujte na `/admin/revize-receptu`. Pokud se základní verze změní, vyžádejte nový návrh. Zamítnutá fotografie se smaže. Při schválení se nová fotografie zařadí na začátek galerie.
- `POST /api/v1/ingredients` založí samostatnou surovinu ke schválení (`approved: false`), např. `{"name":"borůvky","kcal_per_100g":57,"nutrition_source":"Zdroj hodnoty"}`. Povinný je pouze název. Existující název vrací 409.

Volitelné pole `servings` udává počet porcí (celé číslo 1 až 65535). Hodnota `null` údaj odstraní. Při úpravě vynechané pole zachová původní hodnotu. Při vytvoření z `legacy_id` se vynechaný počet porcí převezme z importu, pokud je kladný.

Nové suroviny z API včetně těch vytvořených při ukládání receptu čekají na schválení v administraci. Stav existujících surovin se nemění. Zveřejnění receptu je na schválení surovin nezávislé.

## Fotografie

Pro vytvoření receptu, úpravu receptu i vytvoření suroviny lze poslat POST multipart/form-data s polem data (řetězec JSON) a souborem photo. Při samotné změně fotky lze data vynechat. Jeden požadavek přijímá jednu fotografii JPG, PNG nebo WebP do 5 MiB a 16 milionů pixelů. Platí také případné nižší limity PHP. Výstup je WebP do 1600 × 1600 px. Nová fotografie se stane hlavní a původní zůstanou v galerii.

Příklad v PowerShellu pro místní prostředí se spuštěným PHP serverem na portu 8080

```powershell
$key = (Get-Content -Raw config/recipe-api.key).Trim()
$headers = @{ Authorization = "Bearer $key" }
$api = 'http://127.0.0.1:8080/api/v1'
Invoke-RestMethod "$api/imports?limit=5" -Headers $headers
# PowerShell 7, dosaďte ID konceptu a vlastní soubor
Invoke-RestMethod "$api/recipes/123" -Method Post -Headers $headers -Form @{
    data = '{"minutes":15}'
    photo = Get-Item ./foto.jpg
}
```

## Chyby

Tělo má tvar `{"error":"Zpráva"}`. Kódy 400 a 422 označují chybu vstupu, 401 neplatný klíč, 404 nenalezený záznam, 405 nepovolenou metodu, 409 konflikt importu či názvu, 415 neplatný formát požadavku, 500 interní chybu a 503 chybějící konfiguraci. Při selhání zápisu se databázové změny vracejí zpět.
