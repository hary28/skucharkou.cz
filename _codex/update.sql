-- skucharkou.cz | Aktualizace existující databáze po migraci 019.
-- Při každém nasazení importujte celý soubor do vybrané databáze.
-- Nové změny přidávejte na konec a zajistěte jejich opakovatelnost.

-- 020 | MCP OAuth
CREATE TABLE IF NOT EXISTS mcp_clients (
	id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
	auth_method VARCHAR(24) NOT NULL,
	secret_hash CHAR(64) CHARACTER SET ascii NULL,
	created_at INT UNSIGNED NOT NULL,
	source_hash CHAR(64) CHARACTER SET ascii NOT NULL,
	KEY registration_limit (source_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mcp_grants (
	id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
	client_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	user_id INT UNSIGNED NOT NULL,
	session_version INT UNSIGNED NOT NULL,
	scope VARCHAR(64) NOT NULL,
	challenge CHAR(43) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	code_hash CHAR(64) CHARACTER SET ascii UNIQUE,
	access_hash CHAR(64) CHARACTER SET ascii UNIQUE,
	refresh_hash CHAR(64) CHARACTER SET ascii UNIQUE,
	access_until INT UNSIGNED NOT NULL DEFAULT 0,
	expires INT UNSIGNED NOT NULL,
	KEY (expires),
	FOREIGN KEY (client_id) REFERENCES mcp_clients(id) ON DELETE CASCADE,
	FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mcp_used_refresh (
	token_hash CHAR(64) CHARACTER SET ascii PRIMARY KEY,
	grant_id INT UNSIGNED NOT NULL,
	FOREIGN KEY (grant_id) REFERENCES mcp_grants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 021 | Počet porcí
SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'recipes' AND COLUMN_NAME = 'servings'
), 'DO 0', 'ALTER TABLE recipes ADD COLUMN servings SMALLINT UNSIGNED NULL DEFAULT NULL AFTER preparation_minutes');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

-- 022 | Stávající suroviny zůstanou schválené, nové čekají na kontrolu.
SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ingredients' AND COLUMN_NAME = 'is_approved'
), 'DO 0', 'ALTER TABLE ingredients ADD COLUMN is_approved TINYINT(1) NOT NULL DEFAULT 1');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ingredients' AND COLUMN_NAME = 'is_approved' AND COLUMN_DEFAULT = '0'
), 'DO 0', 'ALTER TABLE ingredients ALTER COLUMN is_approved SET DEFAULT 0');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.STATISTICS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ingredients' AND INDEX_NAME = 'ingredients_approval'
), 'DO 0', 'ALTER TABLE ingredients ADD INDEX ingredients_approval (is_approved, name(180), id)');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

-- 023 | Revize receptů
CREATE TABLE IF NOT EXISTS recipe_revisions (
	id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
	recipe_id INT UNSIGNED NOT NULL,
	status ENUM('review','approved','rejected') NOT NULL DEFAULT 'review',
	base_hash CHAR(64) CHARACTER SET ascii NOT NULL,
	original MEDIUMTEXT NOT NULL,
	proposal MEDIUMTEXT NOT NULL,
	image_path VARCHAR(255) DEFAULT NULL,
	created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
	decided_at DATETIME DEFAULT NULL,
	decided_by INT UNSIGNED DEFAULT NULL,
	KEY review_queue (status, id),
	KEY recipe_review (recipe_id, status),
	CONSTRAINT revision_recipe FOREIGN KEY (recipe_id) REFERENCES recipes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 024 | Trvalé vyřazení z fronty importu
CREATE TABLE IF NOT EXISTS recipe_import_rejections (
	legacy_id INT UNSIGNED NOT NULL PRIMARY KEY,
	reason VARCHAR(32) NOT NULL,
	note VARCHAR(500) NULL,
	duplicate_of_recipe_id INT UNSIGNED NULL,
	rejected_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
	CONSTRAINT rejection_import FOREIGN KEY (legacy_id) REFERENCES recipe_imports(legacy_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 025 | Původní názvy sloučených surovin
CREATE TABLE IF NOT EXISTS ingredient_aliases (
	source_id INT UNSIGNED NOT NULL PRIMARY KEY,
	ingredient_id INT UNSIGNED NOT NULL,
	name VARCHAR(200) NOT NULL,
	created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
	KEY alias_lookup (name(180)),
	KEY alias_target (ingredient_id),
	CONSTRAINT alias_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
