# skucharkou.cz

Při čištění `_codex/` ponechte `_codex/update.sql` a adresář `_codex/tools/`. Obsahuje migrační skripty, SQL a podklady kategorií.

## Aktualizace databáze

Při každém nasazení vyberte v Admineru nebo phpMyAdmin správnou databázi a importujte celý soubor `_codex/update.sql` v UTF-8. Obsahuje změny od 020 včetně. Jednotlivé skripty 020–023 jsou archivní. Opakovaný import zachová existující data.

Výchozím stavem je existující databáze po migraci 019 s tabulkami InnoDB. Pro starší instalace platí jednorázový postup níže.

## Úvodní stránka a články

Po migraci 018 spusťte jednou `_codex/tools/sql/019-home-content.sql` v UTF-8. Nasaďte i `app/Modules/Frontend/legacy-recipe-slugs.json` pro převod dříve uložených oblíbených receptů a historie. Obnovte cache Nette v `temp/cache/` a spusťte `php _codex/tools/build-assets.php`.

Články spravují uživatelé s oprávněním `recipeManagement` na `/admin/clanky`. Článek může přebírat obrázek a odkaz z publikovaného receptu. Výběry na úvodní stránce lze upravit v editaci receptu. Pořadí otázek průvodce odpovídá krokům API, v tabulce `guide_questions` upravujte pouze texty. Zkrácené názvy záložek jsou v `category_sections.tab_label`.

## Adminer

V administraci otevřete odkaz Adminer (`/admin/adminer`). Každý požadavek vyžaduje aktivní přihlášení s oprávněním `administration`. Přihlášení k databázi zůstává samostatné.

Při aktualizaci přepište pouze `private/adminer.php`. Adresář `private/` leží vedle `app/` mimo veřejný kořen `www/`. Při nasazení odstraňte staré kopie `app/Private/adminer.php`, `app/private/adminer/adminer.php`, `app/Modules/Adminer/adminer.php`, `www/adminer.php` a `www/database.php` a obnovte cache Nette v `temp/cache/`. Ověřte v anonymním okně, že úvodní stránka zobrazuje recepty a `/admin/adminer` přesměruje na přihlášení do administrace.

## Kategorie receptů

Po migracích 015 a 016 nasaďte i adresář `_codex/tools/category-photos/`, soubor `_codex/tools/category-sections.json` a SQL 018. V kořeni projektu spusťte `php _codex/tools/seed-category-sections.php`. Příkaz sám provede migraci 018, pokud chybí, a doplní číselník i soubory v `www/data/categories/`. Následně obnovte cache Nette. Skript páruje položky podle slugu. Při dalším spuštění může znovu založit ručně smazané nebo přejmenované adresy.

Administrace a katalog API nabízejí všechny sekce. Menu zobrazuje jen kategorie s publikovanými recepty. Osm původních ikon určuje zkratky na hlavní stránce. Nové kategorie používají v menu náhled z fotografie záhlaví.

## CSS a JavaScript

Vlastní styly ve `www/css/frontend/` a `www/css/admin/` jsou v souborech `.scss`. Zdroje JavaScriptu jsou ve `www/js/`. Seznam a pořadí vstupních souborů určuje [config/assets.json](config/assets.json). Ve složkách `libs/` jsou hotové knihovny Bootstrap a Quill, jejichž styly jsou v CSS.

Z kořene projektu nainstalujte závislosti a sestavte balíky:

```sh
composer install
php _codex/tools/build-assets.php
```

Komponenta `assets` při vykreslení stránky kontroluje, zda se zdroje změnily. Změněné balíky automaticky sestaví přímo v PHP přes WebLoader, ScssPhp a JSMin. PHP k tomu potřebuje právo zápisu do `temp/`, `www/css/` a `www/js/`. Node.js ani npm nejsou potřeba.

Veřejná část načítá `frontend.min.css` a `frontend.min.js`. Administrace načítá `admin.min.css` a `admin.min.js`. Tyto výstupy patří do repozitáře a ručně se neupravují. Sestavení ani načítání balíků nevyžaduje složku `_codex/`.
