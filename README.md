# skucharkou.cz

## Lokální spuštění

Projekt vyžaduje PHP 8.2 nebo novější a Composer.

```sh
composer install
php -S 127.0.0.1:8000 -t www
```

Úvodní stránka je na <http://127.0.0.1:8000/>. Kořenem webového serveru je adresář `www/`. Aplikace zapisuje do adresářů `log/` a `temp/`.

## Administrace

Administrace je na <http://127.0.0.1:8000/administrace>. Vyžaduje MariaDB nebo MySQL, PHP ovladač `pdo_mysql` a podporu Argon2id.

Při instalaci na novém prostředí vytvořte databázi `skucharkou_cz`, spusťte v ní `database/001-admin.sql` a zkopírujte `config/local.example.neon` do `config/local.neon`. Upravte připojení podle svého prostředí. Databázový účet aplikace potřebuje `SELECT`, `INSERT` a `UPDATE` nad oběma tabulkami administrace a `DELETE` nad tabulkou `admin_login_limits`.

První účet založíte v kořeni projektu. Příkaz vypíše vygenerované heslo do terminálu.

```sh
php bin/create-admin.php spravce@example.cz "Jméno správce"
```

Další uživatele lze zakládat a upravovat v administraci. Každý aktivní účet má oprávnění správce. Změna hesla nebo deaktivace ukončí stávající přihlášení daného uživatele.
