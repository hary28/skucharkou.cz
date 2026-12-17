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

-- 026 | Formátované články a seřazené doporučené recepty
SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'slug'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN slug VARCHAR(160) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'perex_html'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN perex_html TEXT NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'body_html'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN body_html MEDIUMTEXT NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'image_path'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN image_path VARCHAR(255) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'image_alt'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN image_alt VARCHAR(255) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

CREATE TABLE IF NOT EXISTS article_recipes (
	article_id INT UNSIGNED NOT NULL,
	recipe_id INT UNSIGNED NOT NULL,
	position SMALLINT UNSIGNED NOT NULL,
	PRIMARY KEY (article_id, recipe_id),
	UNIQUE KEY article_position (article_id, position),
	CONSTRAINT article_recipes_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE,
	CONSTRAINT article_recipes_recipe FOREIGN KEY (recipe_id) REFERENCES recipes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO article_recipes (article_id, recipe_id, position)
SELECT a.id, a.recipe_id, 0 FROM articles a
WHERE a.recipe_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM article_recipes ar WHERE ar.article_id = a.id);

-- 027 | Vydání článků, čtenost, štítky a související články
SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'publish_at'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN publish_at BIGINT UNSIGNED NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'view_count'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN view_count BIGINT UNSIGNED NOT NULL DEFAULT 0');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

CREATE TABLE IF NOT EXISTS article_daily_views (
	article_id INT UNSIGNED NOT NULL,
	view_day DATE NOT NULL,
	views INT UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY (article_id, view_day),
	CONSTRAINT article_views_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS article_tags (
	article_id INT UNSIGNED NOT NULL,
	slug VARCHAR(100) NOT NULL,
	label VARCHAR(60) NOT NULL,
	position SMALLINT UNSIGNED NOT NULL,
	PRIMARY KEY (article_id, slug),
	KEY tag_articles (slug, article_id),
	CONSTRAINT article_tags_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS article_related (
	article_id INT UNSIGNED NOT NULL,
	related_id INT UNSIGNED NOT NULL,
	position SMALLINT UNSIGNED NOT NULL,
	PRIMARY KEY (article_id, related_id),
	UNIQUE KEY related_position (article_id, position),
	CONSTRAINT related_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE,
	CONSTRAINT related_target FOREIGN KEY (related_id) REFERENCES articles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 028 | SEO článků, profil autora a obrázek pro sdílení
SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'seo_title'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN seo_title VARCHAR(200) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'meta_description'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN meta_description VARCHAR(320) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'author_name'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN author_name VARCHAR(120) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'author_bio'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN author_bio VARCHAR(1000) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'author_url'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN author_url VARCHAR(500) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'share_path'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN share_path VARCHAR(255) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'share_alt'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN share_alt VARCHAR(255) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND COLUMN_NAME = 'modified_at'
), 'DO 0', 'ALTER TABLE articles ADD COLUMN modified_at BIGINT UNSIGNED NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

-- 029 | Recipe nutrition. USDA SR28 proxies and estimated edible weights in grams.
SET @seed_batch = NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='recipes' AND COLUMN_NAME='nutrition_batch');
SET @ddl = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ingredients' AND COLUMN_NAME='protein_per_100g'), 'DO 0', 'ALTER TABLE ingredients ADD COLUMN protein_per_100g DECIMAL(5,2) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;
SET @ddl = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ingredients' AND COLUMN_NAME='fat_per_100g'), 'DO 0', 'ALTER TABLE ingredients ADD COLUMN fat_per_100g DECIMAL(5,2) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;
SET @ddl = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ingredients' AND COLUMN_NAME='carbs_per_100g'), 'DO 0', 'ALTER TABLE ingredients ADD COLUMN carbs_per_100g DECIMAL(5,2) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;
SET @ddl = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ingredients' AND COLUMN_NAME='fiber_per_100g'), 'DO 0', 'ALTER TABLE ingredients ADD COLUMN fiber_per_100g DECIMAL(5,2) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;
SET @ddl = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ingredients' AND COLUMN_NAME='macro_source'), 'DO 0', 'ALTER TABLE ingredients ADD COLUMN macro_source VARCHAR(255) NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;
SET @ddl = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='recipes' AND COLUMN_NAME='nutrition_batch'), 'DO 0', 'ALTER TABLE recipes ADD COLUMN nutrition_batch TINYINT UNSIGNED NOT NULL DEFAULT 0');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;
SET @ddl = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='recipes' AND COLUMN_NAME='kcal_override'), 'DO 0', 'ALTER TABLE recipes ADD COLUMN kcal_override INT UNSIGNED NULL');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;
CREATE TABLE IF NOT EXISTS nutrition_weights (
 ingredient_id INT UNSIGNED NOT NULL,
 recipe_id INT UNSIGNED NOT NULL DEFAULT 0,
 unit_code VARCHAR(40) NOT NULL,
 grams DECIMAL(10,3) NOT NULL,
 PRIMARY KEY (ingredient_id,recipe_id,unit_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
UPDATE ingredients SET protein_per_100g=13.04, fat_per_100g=1.51, carbs_per_100g=71.47, fiber_per_100g=3.20, macro_source='Odhad podle USDA SR28, NDB 20120' WHERE id=1 AND name='Pappardelle' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.00, fat_per_100g=0.10, carbs_per_100g=6.00, fiber_per_100g=0.50, macro_source='Odhad podle USDA SR28, NDB 11422' WHERE id=6 AND name='Dýně hokkaido' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=23.66, fat_per_100g=1.48, carbs_per_100g=0.14, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 05219' WHERE id=22 AND name='Krůtí řízek' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=8.10, fat_per_100g=7.24, carbs_per_100g=3.96, fiber_per_100g=8.67, macro_source='Odhad podle USDA SR28, NDB 02046, upraveno podle kcal' WHERE id=23 AND name='Hořčice' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=3.09, fat_per_100g=0.34, carbs_per_100g=2.26, fiber_per_100g=1.00, macro_source='Odhad podle USDA SR28, NDB 11260' WHERE id=24 AND name='Žampiony' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.35, fat_per_100g=0.24, carbs_per_100g=6.60, fiber_per_100g=0.30, macro_source='Odhad podle USDA SR28, NDB 09152' WHERE id=25 AND name='Citronová šťáva' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=24.70, fat_per_100g=17.60, carbs_per_100g=3.50, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01208' WHERE id=26 AND name='Eidam' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=100.00, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 04514' WHERE id=27 AND name='Rostlinný olej' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.10, fat_per_100g=0.10, carbs_per_100g=7.64, fiber_per_100g=1.70, macro_source='Odhad podle USDA SR28, NDB 11282' WHERE id=28 AND name='Cibule' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=4.32, fat_per_100g=0.47, carbs_per_100g=14.81, fiber_per_100g=4.10, macro_source='Odhad podle USDA SR28, NDB 11546' WHERE id=29 AND name='Rajčatový protlak' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.07, fat_per_100g=0.00, carbs_per_100g=2.60, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 14106' WHERE id=30 AND name='Bílé víno' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=2.52, fat_per_100g=1.20, carbs_per_100g=3.53, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 06172' WHERE id=31 AND name='Drůbeží vývar' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=7.61, fat_per_100g=8.36, carbs_per_100g=48.67, fiber_per_100g=26.30, macro_source='Odhad podle USDA SR28, NDB 02004' WHERE id=32 AND name='Bobkový list' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.86, fat_per_100g=0.17, carbs_per_100g=2.94, fiber_per_100g=1.70, macro_source='Odhad podle USDA SR28, NDB 11333' WHERE id=33 AND name='Zelená paprika' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.88, fat_per_100g=0.20, carbs_per_100g=2.69, fiber_per_100g=1.20, macro_source='Odhad podle USDA SR28, NDB 11529' WHERE id=34 AND name='Rajče' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=3.31, fat_per_100g=5.86, carbs_per_100g=6.60, fiber_per_100g=14.10, macro_source='Odhad podle USDA SR28, NDB 02063' WHERE id=35 AND name='Rozmarýn' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=5.56, fat_per_100g=1.68, carbs_per_100g=10.45, fiber_per_100g=14.00, macro_source='Odhad podle USDA SR28, NDB 02049' WHERE id=36 AND name='Tymián' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=0.00, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 02047' WHERE id=37 AND name='Sůl' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=13.87, fat_per_100g=4.35, carbs_per_100g=51.58, fiber_per_100g=33.77, macro_source='Odhad podle USDA SR28, NDB 02030, upraveno podle kcal' WHERE id=38 AND name='Černý pepř' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.26, fat_per_100g=0.05, carbs_per_100g=90.37, fiber_per_100g=0.90, macro_source='Odhad podle USDA SR28, NDB 20027' WHERE id=39 AND name='Škrob' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=21.75, fat_per_100g=3.85, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 13227' WHERE id=40 AND name='Hovězí kližka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=14.14, fat_per_100g=12.89, carbs_per_100g=19.09, fiber_per_100g=34.90, macro_source='Odhad podle USDA SR28, NDB 02028' WHERE id=42 AND name='Mletá sladká paprika' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.97, fat_per_100g=0.09, carbs_per_100g=1.20, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 06170' WHERE id=43 AND name='Vývar' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=100.00, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 04002' WHERE id=44 AND name='Sádlo' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=6.59, fat_per_100g=2.48, carbs_per_100g=34.78, fiber_per_100g=2.01, macro_source='Odhad podle USDA SR28, NDB 18069, upraveno podle kcal' WHERE id=46 AND name='Houskový knedlík' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=20.95, fat_per_100g=2.17, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 10060' WHERE id=47 AND name='Vepřová panenka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=2.05, fat_per_100g=0.09, carbs_per_100g=15.39, fiber_per_100g=2.10, macro_source='Odhad podle USDA SR28, NDB 11352' WHERE id=48 AND name='Brambory' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=100.00, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 04514' WHERE id=50 AND name='Olej' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=17.83, fat_per_100g=5.60, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 15008' WHERE id=52 AND name='Filet z kapra' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=10.33, fat_per_100g=0.98, carbs_per_100g=73.61, fiber_per_100g=2.70, macro_source='Odhad podle USDA SR28, NDB 20081' WHERE id=53 AND name='Mouka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=12.56, fat_per_100g=9.51, carbs_per_100g=0.72, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01123' WHERE id=54 AND name='Vejce' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=13.35, fat_per_100g=5.30, carbs_per_100g=67.48, fiber_per_100g=4.50, macro_source='Odhad podle USDA SR28, NDB 18079' WHERE id=55 AND name='Strouhanka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.10, fat_per_100g=0.30, carbs_per_100g=6.52, fiber_per_100g=2.80, macro_source='Odhad podle USDA SR28, NDB 09150' WHERE id=57 AND name='Citron' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=2.68, fat_per_100g=8.20, carbs_per_100g=9.87, fiber_per_100g=1.30, macro_source='Odhad podle USDA SR28, NDB 11414' WHERE id=59 AND name='Hotový bramborový salát' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=31.02, fat_per_100g=3.57, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 05064' WHERE id=60 AND name='Grilovaná kuřecí prsa' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=2.00, fat_per_100g=14.66, carbs_per_100g=1.83, fiber_per_100g=6.70, macro_source='Odhad podle USDA SR28, NDB 09037' WHERE id=61 AND name='Avokádo' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.88, fat_per_100g=0.20, carbs_per_100g=2.69, fiber_per_100g=1.20, macro_source='Odhad podle USDA SR28, NDB 11529' WHERE id=62 AND name='Cherry rajčata' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.36, fat_per_100g=0.15, carbs_per_100g=1.57, fiber_per_100g=1.30, macro_source='Odhad podle USDA SR28, NDB 11253' WHERE id=63 AND name='Listový salát' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=100.00, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 04053' WHERE id=65 AND name='Olivový olej' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=6.36, fat_per_100g=0.50, carbs_per_100g=30.96, fiber_per_100g=2.10, macro_source='Odhad podle USDA SR28, NDB 11215' WHERE id=69 AND name='Česnek' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=35.75, fat_per_100g=25.83, carbs_per_100g=3.22, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01033' WHERE id=71 AND name='Parmazán' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=3.15, fat_per_100g=0.64, carbs_per_100g=1.05, fiber_per_100g=1.60, macro_source='Odhad podle USDA SR28, NDB 02044' WHERE id=72 AND name='Bazalka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.61, fat_per_100g=0.25, carbs_per_100g=5.32, fiber_per_100g=0.68, macro_source='Odhad podle USDA SR28, NDB 11216, upraveno podle kcal' WHERE id=76 AND name='Čerstvý zázvor' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=3.13, fat_per_100g=10.39, carbs_per_100g=4.73, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01049' WHERE id=78 AND name='Smetana' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=30.23, fat_per_100g=49.05, carbs_per_100g=4.71, fiber_per_100g=6.00, macro_source='Odhad podle USDA SR28, NDB 12014' WHERE id=80 AND name='Dýňová semínka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=10.33, fat_per_100g=0.98, carbs_per_100g=73.61, fiber_per_100g=2.70, macro_source='Odhad podle USDA SR28, NDB 20081' WHERE id=81 AND name='Hladká mouka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=3.30, fat_per_100g=1.98, carbs_per_100g=4.80, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01079' WHERE id=82 AND name='Mléko' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.10, fat_per_100g=0.40, carbs_per_100g=44.70, fiber_per_100g=2.20, macro_source='Odhad podle USDA SR28, NDB 18371' WHERE id=84 AND name='Prášek do pečiva' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.85, fat_per_100g=81.11, carbs_per_100g=0.06, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01145' WHERE id=85 AND name='Máslo' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.20, fat_per_100g=0.65, carbs_per_100g=5.44, fiber_per_100g=6.50, macro_source='Odhad podle USDA SR28, NDB 09302' WHERE id=86 AND name='Maliny' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.74, fat_per_100g=0.33, carbs_per_100g=12.09, fiber_per_100g=2.40, macro_source='Odhad podle USDA SR28, NDB 09050' WHERE id=87 AND name='Borůvky' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.04, fat_per_100g=0.06, carbs_per_100g=67.04, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 19353' WHERE id=88 AND name='Javorový sirup' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=0.00, carbs_per_100g=99.77, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 19336' WHERE id=91 AND name='Moučkový cukr' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=15.86, fat_per_100g=26.54, carbs_per_100g=3.59, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01125' WHERE id=92 AND name='Žloutek' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=0.10, carbs_per_100g=36.10, fiber_per_100g=1.50, macro_source='Odhad podle USDA SR28, NDB 43344' WHERE id=93 AND name='Rybízová marmeláda' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=10.60, fat_per_100g=9.10, carbs_per_100g=58.70, fiber_per_100g=1.00, macro_source='Odhad podle USDA SR28, NDB 18175' WHERE id=94 AND name='Piškoty' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=12.51, fat_per_100g=29.59, carbs_per_100g=20.90, fiber_per_100g=37.00, macro_source='Odhad podle USDA SR28, NDB 19165, upraveno podle kcal' WHERE id=96 AND name='Kakao' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=6.88, fat_per_100g=64.53, carbs_per_100g=7.35, fiber_per_100g=16.30, macro_source='Odhad podle USDA SR28, NDB 12108' WHERE id=98 AND name='Strouhaný kokos' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=15.23, fat_per_100g=65.21, carbs_per_100g=7.01, fiber_per_100g=6.70, macro_source='Odhad podle USDA SR28, NDB 12155' WHERE id=101 AND name='Vlašské ořechy' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=0.00, carbs_per_100g=99.98, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 19335' WHERE id=102 AND name='Cukr' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=0.00, carbs_per_100g=99.98, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 19335' WHERE id=103 AND name='Vanilkový cukr' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=14.16, fat_per_100g=4.44, carbs_per_100g=67.97, fiber_per_100g=3.30, macro_source='Odhad podle USDA SR28, NDB 20109' WHERE id=104 AND name='Flíčky' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=16.60, fat_per_100g=19.38, carbs_per_100g=2.53, fiber_per_100g=1.30, macro_source='Odhad podle USDA SR28, NDB 07029, upraveno podle kcal' WHERE id=108 AND name='Vařené uzené maso' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=15.51, fat_per_100g=16.19, carbs_per_100g=2.74, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 07024' WHERE id=110 AND name='Drůbeží špekáček' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=13.04, fat_per_100g=1.51, carbs_per_100g=71.47, fiber_per_100g=3.20, macro_source='Odhad podle USDA SR28, NDB 20120' WHERE id=113 AND name='Penne' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=22.50, fat_per_100g=2.62, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 05062' WHERE id=114 AND name='Kuřecí prsa' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=6.15, fat_per_100g=34.44, carbs_per_100g=5.52, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01017' WHERE id=117 AND name='Smetanový tavený sýr' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=21.40, fat_per_100g=28.74, carbs_per_100g=2.34, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01004' WHERE id=118 AND name='Niva' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=3.13, fat_per_100g=10.39, carbs_per_100g=4.73, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01049' WHERE id=119 AND name='Smetana na vaření 12 %' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=0.00, carbs_per_100g=99.98, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 19335' WHERE id=125 AND name='Cukr krystal' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=11.69, fat_per_100g=28.10, carbs_per_100g=2.97, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 07022' WHERE id=133 AND name='Párky' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.99, fat_per_100g=0.30, carbs_per_100g=3.93, fiber_per_100g=2.10, macro_source='Odhad podle USDA SR28, NDB 11821' WHERE id=135 AND name='Sterilovaná kapie' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=11.49, fat_per_100g=39.34, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 05139' WHERE id=136 AND name='Kachna' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=19.77, fat_per_100g=14.59, carbs_per_100g=11.90, fiber_per_100g=38.00, macro_source='Odhad podle USDA SR28, NDB 02005' WHERE id=141 AND name='Kmín' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=0.00, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 14411' WHERE id=143 AND name='Voda' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=10.33, fat_per_100g=0.98, carbs_per_100g=73.61, fiber_per_100g=2.70, macro_source='Odhad podle USDA SR28, NDB 20081' WHERE id=144 AND name='Polohrubá mouka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=8.40, fat_per_100g=1.90, carbs_per_100g=10.00, fiber_per_100g=8.10, macro_source='Odhad podle USDA SR28, NDB 18374' WHERE id=146 AND name='Čerstvé droždí' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=0.00, carbs_per_100g=99.98, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 19335' WHERE id=150 AND name='Skořicový cukr' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=8.50, fat_per_100g=3.30, carbs_per_100g=42.50, fiber_per_100g=5.80, macro_source='Odhad podle USDA SR28, NDB 18060' WHERE id=152 AND name='Chléb' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=22.50, fat_per_100g=2.62, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 05062' WHERE id=153 AND name='Kuřecí maso' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.42, fat_per_100g=0.25, carbs_per_100g=3.33, fiber_per_100g=3.80, macro_source='Odhad podle USDA SR28, NDB 11579' WHERE id=155 AND name='Sterilované zeleninové lečo' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=24.70, fat_per_100g=17.60, carbs_per_100g=3.50, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01208' WHERE id=156 AND name='Tvrdý sýr' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=16.37, fat_per_100g=4.28, carbs_per_100g=6.32, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 05150' WHERE id=162 AND name='Husí játra' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=9.34, fat_per_100g=21.23, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 10005, upraveno podle kcal' WHERE id=163 AND name='Vepřový bůček' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=12.62, fat_per_100g=79.36, carbs_per_100g=1.28, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 10123, upraveno podle kcal' WHERE id=164 AND name='Špek' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=99.80, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 04576' WHERE id=165 AND name='Husí sádlo' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.87, fat_per_100g=0.59, carbs_per_100g=6.94, fiber_per_100g=4.55, macro_source='Odhad podle USDA SR28, NDB 02030, upraveno podle kcal' WHERE id=171 AND name='Celý zelený pepř' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=17.18, fat_per_100g=17.99, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 10070' WHERE id=172 AND name='Vepřová krkovice' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=15.30, fat_per_100g=19.87, carbs_per_100g=0.73, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 07010' WHERE id=174 AND name='Šunkový salám' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=12.62, fat_per_100g=39.69, carbs_per_100g=1.28, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 10123' WHERE id=175 AND name='Anglická slanina' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.42, fat_per_100g=0.25, carbs_per_100g=3.33, fiber_per_100g=3.80, macro_source='Odhad podle USDA SR28, NDB 11579' WHERE id=176 AND name='Zeleninové lečo' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=2.84, fat_per_100g=36.08, carbs_per_100g=2.74, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01053' WHERE id=177 AND name='Smetana ke šlehání' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=14.14, fat_per_100g=12.89, carbs_per_100g=19.09, fiber_per_100g=34.90, macro_source='Odhad podle USDA SR28, NDB 02028' WHERE id=181 AND name='Grilovací koření' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=21.94, fat_per_100g=5.74, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 23366' WHERE id=182 AND name='Hovězí svíčková' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=12.62, fat_per_100g=55.47, carbs_per_100g=1.28, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 10123, upraveno podle kcal' WHERE id=183 AND name='Uzená slanina' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.93, fat_per_100g=0.24, carbs_per_100g=6.78, fiber_per_100g=2.80, macro_source='Odhad podle USDA SR28, NDB 11124' WHERE id=188 AND name='Mrkev' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.20, fat_per_100g=0.30, carbs_per_100g=13.09, fiber_per_100g=4.90, macro_source='Odhad podle USDA SR28, NDB 11298' WHERE id=189 AND name='Kořenová petržel' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.50, fat_per_100g=0.30, carbs_per_100g=7.40, fiber_per_100g=1.80, macro_source='Odhad podle USDA SR28, NDB 11141' WHERE id=190 AND name='Celer' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.97, fat_per_100g=0.09, carbs_per_100g=1.20, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 06170' WHERE id=191 AND name='Masový vývar' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=6.09, fat_per_100g=8.69, carbs_per_100g=50.52, fiber_per_100g=21.60, macro_source='Odhad podle USDA SR28, NDB 02001' WHERE id=193 AND name='Nové koření' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=2.44, fat_per_100g=19.35, carbs_per_100g=4.63, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01056' WHERE id=195 AND name='Zakysaná smetana' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.46, fat_per_100g=0.13, carbs_per_100g=8.37, fiber_per_100g=3.60, macro_source='Odhad podle USDA SR28, NDB 09078' WHERE id=198 AND name='Brusinky' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=2.84, fat_per_100g=36.08, carbs_per_100g=2.74, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01053' WHERE id=199 AND name='Šlehačka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=11.69, fat_per_100g=28.10, carbs_per_100g=2.97, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 07022' WHERE id=200 AND name='Špekáček' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.46, fat_per_100g=0.00, carbs_per_100g=3.55, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 14003' WHERE id=202 AND name='Černé pivo' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.04, fat_per_100g=0.10, carbs_per_100g=27.10, fiber_per_100g=0.30, macro_source='Odhad podle USDA SR28, NDB 11935' WHERE id=203 AND name='Ostrý kečup' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=8.10, fat_per_100g=7.24, carbs_per_100g=3.96, fiber_per_100g=8.67, macro_source='Odhad podle USDA SR28, NDB 02046, upraveno podle kcal' WHERE id=204 AND name='Plnotučná hořčice' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.87, fat_per_100g=0.44, carbs_per_100g=7.31, fiber_per_100g=1.50, macro_source='Odhad podle USDA SR28, NDB 11819' WHERE id=205 AND name='Feferonka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=3.47, fat_per_100g=3.25, carbs_per_100g=4.66, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01116' WHERE id=207 AND name='Bílý jogurt' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.51, fat_per_100g=0.11, carbs_per_100g=14.26, fiber_per_100g=1.30, macro_source='Odhad podle USDA SR28, NDB 09354' WHERE id=208 AND name='Kompotovaný ananas' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=24.70, fat_per_100g=17.60, carbs_per_100g=3.50, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01208' WHERE id=209 AND name='Plátkový sýr' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=17.17, fat_per_100g=20.00, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 23572' WHERE id=214 AND name='Mleté hovězí maso' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=16.56, fat_per_100g=23.41, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 17224' WHERE id=215 AND name='Mleté skopové maso' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=17.81, fat_per_100g=22.27, carbs_per_100g=33.74, fiber_per_100g=10.50, macro_source='Odhad podle USDA SR28, NDB 02014' WHERE id=219 AND name='Římský kmín' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=9.53, fat_per_100g=8.68, carbs_per_100g=12.86, fiber_per_100g=23.51, macro_source='Odhad podle USDA SR28, NDB 02028, upraveno podle kcal' WHERE id=222 AND name='Směs koření' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=16.85, fat_per_100g=4.04, carbs_per_100g=0.70, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 07028' WHERE id=223 AND name='Vepřová šunka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=2.84, fat_per_100g=36.08, carbs_per_100g=2.74, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01053' WHERE id=225 AND name='Neslazená ušlehaná smetana' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=10.40, fat_per_100g=2.12, carbs_per_100g=42.41, fiber_per_100g=26.20, macro_source='Odhad podle USDA SR28, NDB 02032' WHERE id=226 AND name='Bílý pepř' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=13.04, fat_per_100g=1.51, carbs_per_100g=71.47, fiber_per_100g=3.20, macro_source='Odhad podle USDA SR28, NDB 20120' WHERE id=228 AND name='Kolínka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=15.30, fat_per_100g=35.20, carbs_per_100g=0.73, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 07010, upraveno podle kcal' WHERE id=229 AND name='Gothajský salám' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=12.66, fat_per_100g=7.04, carbs_per_100g=20.26, fiber_per_100g=40.30, macro_source='Odhad podle USDA SR28, NDB 02023' WHERE id=233 AND name='Majoránka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=5.59, fat_per_100g=29.18, carbs_per_100g=33.39, fiber_per_100g=1.15, macro_source='Odhad podle USDA SR28, NDB 18337, upraveno podle kcal' WHERE id=236 AND name='Listové těsto' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=10.53, fat_per_100g=9.41, carbs_per_100g=5.15, fiber_per_100g=11.27, macro_source='Odhad podle USDA SR28, NDB 02046, upraveno podle kcal' WHERE id=237 AND name='Dijonská hořčice' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=21.15, fat_per_100g=49.93, carbs_per_100g=9.05, fiber_per_100g=12.50, macro_source='Odhad podle USDA SR28, NDB 12061' WHERE id=238 AND name='Mandle' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=14.85, fat_per_100g=9.30, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 13929, upraveno podle kcal' WHERE id=239 AND name='Hovězí zadní' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=100.00, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 04514' WHERE id=240 AND name='Slunečnicový olej' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.61, fat_per_100g=0.17, carbs_per_100g=6.76, fiber_per_100g=2.80, macro_source='Odhad podle USDA SR28, NDB 11080' WHERE id=241 AND name='Červená řepa' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.94, fat_per_100g=0.12, carbs_per_100g=9.35, fiber_per_100g=2.40, macro_source='Odhad podle USDA SR28, NDB 09200' WHERE id=242 AND name='Pomeranč' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.04, fat_per_100g=0.00, carbs_per_100g=0.27, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 02068' WHERE id=243 AND name='Vinný ocet' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.50, fat_per_100g=0.30, carbs_per_100g=12.35, fiber_per_100g=1.80, macro_source='Odhad podle USDA SR28, NDB 11246' WHERE id=244 AND name='Pórek' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.63, fat_per_100g=0.03, carbs_per_100g=10.27, fiber_per_100g=1.30, macro_source='Odhad podle USDA SR28, NDB 09238' WHERE id=245 AND name='Kompotované broskve' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=10.33, fat_per_100g=0.98, carbs_per_100g=73.61, fiber_per_100g=2.70, macro_source='Odhad podle USDA SR28, NDB 20081' WHERE id=246 AND name='Hrubá mouka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=21.39, fat_per_100g=3.08, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 05011' WHERE id=247 AND name='Celé kuře' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=14.29, fat_per_100g=14.01, carbs_per_100g=2.63, fiber_per_100g=53.20, macro_source='Odhad podle USDA SR28, NDB 02015' WHERE id=248 AND name='Kari koření' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=20.60, fat_per_100g=3.69, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 05717' WHERE id=249 AND name='Krůtí horní stehno' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.87, fat_per_100g=0.29, carbs_per_100g=2.69, fiber_per_100g=2.40, macro_source='Odhad podle USDA SR28, NDB 11264' WHERE id=250 AND name='Sterilované žampiony' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=8.14, fat_per_100g=0.57, carbs_per_100g=4.13, fiber_per_100g=0.80, macro_source='Odhad podle USDA SR28, NDB 16123' WHERE id=251 AND name='Sójová omáčka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.26, fat_per_100g=0.05, carbs_per_100g=90.37, fiber_per_100g=0.90, macro_source='Odhad podle USDA SR28, NDB 20027' WHERE id=252 AND name='Bramborový škrob' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=20.10, fat_per_100g=0.51, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 15270' WHERE id=253 AND name='Krevety' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=2.97, fat_per_100g=0.79, carbs_per_100g=3.03, fiber_per_100g=3.30, macro_source='Odhad podle USDA SR28, NDB 11297' WHERE id=254 AND name='Petrželová nať' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=17.30, fat_per_100g=4.00, carbs_per_100g=16.10, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 06076' WHERE id=255 AND name='Hovězí bujón' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.50, fat_per_100g=0.30, carbs_per_100g=1.41, fiber_per_100g=1.00, macro_source='Odhad podle USDA SR28, NDB 11937' WHERE id=256 AND name='Sterilovaná okurka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.96, fat_per_100g=74.85, carbs_per_100g=0.57, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 04025' WHERE id=257 AND name='Majonéza' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.69, fat_per_100g=0.17, carbs_per_100g=1.37, fiber_per_100g=1.60, macro_source='Odhad podle USDA SR28, NDB 11143' WHERE id=258 AND name='Řapíkatý celer' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=2.86, fat_per_100g=0.39, carbs_per_100g=1.43, fiber_per_100g=2.20, macro_source='Odhad podle USDA SR28, NDB 11457' WHERE id=259 AND name='Baby špenát' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=2.50, fat_per_100g=0.10, carbs_per_100g=13.60, fiber_per_100g=3.20, macro_source='Odhad podle USDA SR28, NDB 11677' WHERE id=260 AND name='Šalotka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=3.99, fat_per_100g=1.24, carbs_per_100g=27.49, fiber_per_100g=53.10, macro_source='Odhad podle USDA SR28, NDB 02010' WHERE id=261 AND name='Mletá skořice' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=5.97, fat_per_100g=13.00, carbs_per_100g=31.63, fiber_per_100g=33.90, macro_source='Odhad podle USDA SR28, NDB 02011' WHERE id=262 AND name='Hřebíček' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.61, fat_per_100g=0.15, carbs_per_100g=7.15, fiber_per_100g=0.40, macro_source='Odhad podle USDA SR28, NDB 09326' WHERE id=263 AND name='Vodní meloun' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.70, fat_per_100g=0.20, carbs_per_100g=7.74, fiber_per_100g=2.80, macro_source='Odhad podle USDA SR28, NDB 09159' WHERE id=264 AND name='Limetka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.12, fat_per_100g=0.00, carbs_per_100g=98.09, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 19334' WHERE id=265 AND name='Třtinový cukr' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.98, fat_per_100g=0.18, carbs_per_100g=2.88, fiber_per_100g=3.00, macro_source='Odhad podle USDA SR28, NDB 11209' WHERE id=266 AND name='Lilek' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=24.26, fat_per_100g=15.92, carbs_per_100g=2.77, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01028' WHERE id=267 AND name='Mozzarella' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.79, fat_per_100g=0.25, carbs_per_100g=1.57, fiber_per_100g=1.90, macro_source='Odhad podle USDA SR28, NDB 11531' WHERE id=268 AND name='Krájená rajčata v konzervě' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=9.00, fat_per_100g=4.28, carbs_per_100g=26.42, fiber_per_100g=42.50, macro_source='Odhad podle USDA SR28, NDB 02027' WHERE id=269 AND name='Oregano' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.39, fat_per_100g=0.49, carbs_per_100g=4.31, fiber_per_100g=5.30, macro_source='Odhad podle USDA SR28, NDB 09042' WHERE id=270 AND name='Ostružiny' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=20.30, fat_per_100g=12.71, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 13929' WHERE id=271 AND name='Hovězí roštěná' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.06, fat_per_100g=0.20, carbs_per_100g=13.91, fiber_per_100g=2.10, macro_source='Odhad podle USDA SR28, NDB 09070' WHERE id=438 AND name='Třešně' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.23, fat_per_100g=0.07, carbs_per_100g=1.02, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 06615' WHERE id=439 AND name='Zeleninový vývar' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=3.33, fat_per_100g=0.52, carbs_per_100g=9.47, fiber_per_100g=4.00, macro_source='Odhad podle USDA SR28, NDB 11583' WHERE id=440 AND name='Mražená zeleninová směs' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=17.30, fat_per_100g=4.00, carbs_per_100g=16.10, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 06076' WHERE id=441 AND name='Vegeta' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=12.01, fat_per_100g=17.27, carbs_per_100g=29.43, fiber_per_100g=27.20, macro_source='Odhad podle USDA SR28, NDB 02031' WHERE id=442 AND name='Mleté chilli' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=0.00, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 18372' WHERE id=443 AND name='Jedlá soda' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=3.99, fat_per_100g=1.24, carbs_per_100g=27.49, fiber_per_100g=53.10, macro_source='Odhad podle USDA SR28, NDB 02010' WHERE id=444 AND name='Perníkové koření' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.30, fat_per_100g=0.00, carbs_per_100g=82.20, fiber_per_100g=0.20, macro_source='Odhad podle USDA SR28, NDB 19296' WHERE id=445 AND name='Med' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.12, fat_per_100g=60.39, carbs_per_100g=0.69, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 04612' WHERE id=446 AND name='Rostlinný tuk na pečení Hera' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=5.80, fat_per_100g=0.93, carbs_per_100g=29.06, fiber_per_100g=1.80, macro_source='Odhad podle USDA SR28, NDB 20121' WHERE id=447 AND name='Bramborové noky' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=3.63, fat_per_100g=0.57, carbs_per_100g=1.31, fiber_per_100g=2.90, macro_source='Odhad podle USDA SR28, NDB 11463' WHERE id=448 AND name='Mražený špenát' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.26, fat_per_100g=0.17, carbs_per_100g=11.41, fiber_per_100g=2.40, macro_source='Odhad podle USDA SR28, NDB 09003' WHERE id=449 AND name='Jablko' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=19.66, fat_per_100g=4.12, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 05096' WHERE id=450 AND name='Kuřecí stehenní řízek' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=2.13, fat_per_100g=27.65, carbs_per_100g=49.47, fiber_per_100g=6.40, macro_source='Odhad podle USDA SR28, NDB 19922' WHERE id=451 AND name='Tyčinka Margot' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=0.00, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 14037' WHERE id=452 AND name='Koňak' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=20.77, fat_per_100g=6.61, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 15114' WHERE id=453 AND name='Pstruh' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=3.46, fat_per_100g=1.12, carbs_per_100g=4.92, fiber_per_100g=2.10, macro_source='Odhad podle USDA SR28, NDB 02045' WHERE id=454 AND name='Kopr' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=8.85, fat_per_100g=3.33, carbs_per_100g=46.72, fiber_per_100g=2.70, macro_source='Odhad podle USDA SR28, NDB 18069' WHERE id=455 AND name='Bílý toastový chléb' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=16.60, fat_per_100g=18.82, carbs_per_100g=2.53, fiber_per_100g=1.30, macro_source='Odhad podle USDA SR28, NDB 07029, upraveno podle kcal' WHERE id=456 AND name='Uzená krkovice' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.46, fat_per_100g=0.00, carbs_per_100g=3.55, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 14003' WHERE id=457 AND name='Světlé pivo' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=22.98, fat_per_100g=4.07, carbs_per_100g=10.05, fiber_per_100g=37.70, macro_source='Odhad podle USDA SR28, NDB 02003' WHERE id=458 AND name='Sušená bazalka' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=0.00, carbs_per_100g=99.98, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 19335' WHERE id=459 AND name='Cukr krupice' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=16.88, fat_per_100g=21.19, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 10219' WHERE id=460 AND name='Mleté maso míchané' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=0.00, fat_per_100g=0.00, carbs_per_100g=0.00, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 14037' WHERE id=461 AND name='Rum tuzemský' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=9.00, fat_per_100g=5.00, carbs_per_100g=3.98, fiber_per_100g=0.00, macro_source='Odhad podle USDA SR28, NDB 01293' WHERE id=645 AND name='Řecký jogurt' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=2.29, fat_per_100g=1.22, carbs_per_100g=12.34, fiber_per_100g=2.00, macro_source='Odhad podle USDA SR28, NDB 11172' WHERE id=646 AND name='Sterilovaná kukuřice' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=1.65, fat_per_100g=0.21, carbs_per_100g=7.08, fiber_per_100g=1.90, macro_source='Odhad podle USDA SR28, NDB 11547' WHERE id=647 AND name='Rajčatová passata' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE ingredients SET protein_per_100g=9.00, fat_per_100g=4.28, carbs_per_100g=26.42, fiber_per_100g=42.50, macro_source='Odhad podle USDA SR28, NDB 02027' WHERE id=648 AND name='Koření na pizzu' AND macro_source IS NULL AND protein_per_100g IS NULL AND fat_per_100g IS NULL AND carbs_per_100g IS NULL AND fiber_per_100g IS NULL;
UPDATE recipes SET nutrition_batch=1 WHERE @seed_batch AND id=5 AND title='Linecké cukroví' AND servings=1;
UPDATE recipes SET nutrition_batch=1 WHERE @seed_batch AND id=6 AND title='Nepečené kokosové kuličky' AND servings=1;
UPDATE recipes SET nutrition_batch=1 WHERE @seed_batch AND id=7 AND title='Vanilkové rohlíčky' AND servings=1;
UPDATE recipes SET nutrition_batch=1 WHERE @seed_batch AND id=14 AND title='Kakaový máslový krém do vánočního cukroví' AND servings=1;
UPDATE recipes SET nutrition_batch=1 WHERE @seed_batch AND id=41 AND title='Kakaové pracny s vlašskými ořechy a skořicí' AND servings=1;
UPDATE recipes SET nutrition_batch=1 WHERE @seed_batch AND id=52 AND title='Vosí hnízda z piškotů s rumovým krémem' AND servings=1;
UPDATE recipes SET nutrition_batch=1 WHERE @seed_batch AND id=54 AND title='Měkké medové perníčky' AND servings=1;
UPDATE recipes SET nutrition_batch=1 WHERE @seed_batch AND id=62 AND title='Brusinkový džem s jablky a skořicí' AND servings=1;
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',140 FROM ingredients WHERE id=61 AND name='Avokádo';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',0.2 FROM ingredients WHERE id=32 AND name='Bobkový list';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',850 FROM ingredients WHERE id=247 AND name='Celé kuře';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',0.1 FROM ingredients WHERE id=171 AND name='Celý zelený pepř';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',0.05 FROM ingredients WHERE id=38 AND name='Černý pepř';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',150 FROM ingredients WHERE id=241 AND name='Červená řepa';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',100 FROM ingredients WHERE id=28 AND name='Cibule';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',60 FROM ingredients WHERE id=57 AND name='Citron';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',90 FROM ingredients WHERE id=110 AND name='Drůbeží špekáček';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',15 FROM ingredients WHERE id=205 AND name='Feferonka';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',180 FROM ingredients WHERE id=52 AND name='Filet z kapra';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',10 FROM ingredients WHERE id=255 AND name='Hovězí bujón';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',150 FROM ingredients WHERE id=449 AND name='Jablko';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',850 FROM ingredients WHERE id=136 AND name='Kachna';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',15 FROM ingredients WHERE id=253 AND name='Krevety';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',350 FROM ingredients WHERE id=249 AND name='Krůtí horní stehno';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',150 FROM ingredients WHERE id=22 AND name='Krůtí řízek';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',160 FROM ingredients WHERE id=114 AND name='Kuřecí prsa';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',320 FROM ingredients WHERE id=266 AND name='Lilek';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',50 FROM ingredients WHERE id=264 AND name='Limetka';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',75 FROM ingredients WHERE id=188 AND name='Mrkev';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',0.12 FROM ingredients WHERE id=193 AND name='Nové koření';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',130 FROM ingredients WHERE id=242 AND name='Pomeranč';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',180 FROM ingredients WHERE id=244 AND name='Pórek';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',200 FROM ingredients WHERE id=453 AND name='Pstruh';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',120 FROM ingredients WHERE id=34 AND name='Rajče';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',350 FROM ingredients WHERE id=258 AND name='Řapíkatý celer';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',30 FROM ingredients WHERE id=260 AND name='Šalotka';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',100 FROM ingredients WHERE id=200 AND name='Špekáček';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',50 FROM ingredients WHERE id=256 AND name='Sterilovaná okurka';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',90 FROM ingredients WHERE id=451 AND name='Tyčinka Margot';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',50 FROM ingredients WHERE id=54 AND name='Vejce';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',1350 FROM ingredients WHERE id=263 AND name='Vodní meloun';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',50 FROM ingredients WHERE id=24 AND name='Žampiony';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',120 FROM ingredients WHERE id=33 AND name='Zelená paprika';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ks',17 FROM ingredients WHERE id=92 AND name='Žloutek';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',500 FROM ingredients WHERE id=447 AND name='Bramborové noky';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',480 FROM ingredients WHERE id=245 AND name='Kompotované broskve';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',400 FROM ingredients WHERE id=268 AND name='Krájená rajčata v konzervě';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',275 FROM ingredients WHERE id=236 AND name='Listové těsto';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',30 FROM ingredients WHERE id=257 AND name='Majonéza';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',400 FROM ingredients WHERE id=448 AND name='Mražený špenát';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',500 FROM ingredients WHERE id=113 AND name='Penne';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',120 FROM ingredients WHERE id=94 AND name='Piškoty';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',12 FROM ingredients WHERE id=84 AND name='Prášek do pečiva';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',200 FROM ingredients WHERE id=78 AND name='Smetana';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',250 FROM ingredients WHERE id=177 AND name='Smetana ke šlehání';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',200 FROM ingredients WHERE id=119 AND name='Smetana na vaření 12 %';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',100 FROM ingredients WHERE id=117 AND name='Smetanový tavený sýr';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',20 FROM ingredients WHERE id=103 AND name='Vanilkový cukr';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',180 FROM ingredients WHERE id=195 AND name='Zakysaná smetana';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'balení',330 FROM ingredients WHERE id=176 AND name='Zeleninové lečo';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'hrnek',200 FROM ingredients WHERE id=102 AND name='Cukr';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'hrnek',200 FROM ingredients WHERE id=459 AND name='Cukr krupice';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'hrnek',130 FROM ingredients WHERE id=81 AND name='Hladká mouka';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'hrnek',255 FROM ingredients WHERE id=82 AND name='Mléko';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'hrnek',125 FROM ingredients WHERE id=91 AND name='Moučkový cukr';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'hrnek',225 FROM ingredients WHERE id=50 AND name='Olej';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'hrnek',140 FROM ingredients WHERE id=144 AND name='Polohrubá mouka';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'hrnek',85 FROM ingredients WHERE id=98 AND name='Strouhaný kokos';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',10 FROM ingredients WHERE id=252 AND name='Bramborový škrob';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',10 FROM ingredients WHERE id=171 AND name='Celý zelený pepř';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',15 FROM ingredients WHERE id=25 AND name='Citronová šťáva';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',8 FROM ingredients WHERE id=181 AND name='Grilovací koření';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',9 FROM ingredients WHERE id=81 AND name='Hladká mouka';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',15 FROM ingredients WHERE id=23 AND name='Hořčice';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',10 FROM ingredients WHERE id=246 AND name='Hrubá mouka';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',6 FROM ingredients WHERE id=96 AND name='Kakao';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',6 FROM ingredients WHERE id=248 AND name='Kari koření';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',14 FROM ingredients WHERE id=257 AND name='Majonéza';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',2 FROM ingredients WHERE id=233 AND name='Majoránka';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',14 FROM ingredients WHERE id=85 AND name='Máslo';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',21 FROM ingredients WHERE id=445 AND name='Med';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',15 FROM ingredients WHERE id=82 AND name='Mléko';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',7 FROM ingredients WHERE id=42 AND name='Mletá sladká paprika';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',8 FROM ingredients WHERE id=91 AND name='Moučkový cukr';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',7 FROM ingredients WHERE id=225 AND name='Neslazená ušlehaná smetana';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',14 FROM ingredients WHERE id=50 AND name='Olej';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',14 FROM ingredients WHERE id=65 AND name='Olivový olej';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',15 FROM ingredients WHERE id=204 AND name='Plnotučná hořčice';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',14 FROM ingredients WHERE id=27 AND name='Rostlinný olej';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',12 FROM ingredients WHERE id=150 AND name='Skořicový cukr';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',15 FROM ingredients WHERE id=135 AND name='Sterilovaná kapie';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',12 FROM ingredients WHERE id=265 AND name='Třtinový cukr';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžíce',15 FROM ingredients WHERE id=143 AND name='Voda';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',2.3 FROM ingredients WHERE id=38 AND name='Černý pepř';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',4.6 FROM ingredients WHERE id=443 AND name='Jedlá soda';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',2 FROM ingredients WHERE id=248 AND name='Kari koření';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',5 FROM ingredients WHERE id=452 AND name='Koňak';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',0.6 FROM ingredients WHERE id=233 AND name='Majoránka';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',2.3 FROM ingredients WHERE id=42 AND name='Mletá sladká paprika';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',2 FROM ingredients WHERE id=442 AND name='Mleté chilli';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',4.5 FROM ingredients WHERE id=65 AND name='Olivový olej';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',2.5 FROM ingredients WHERE id=444 AND name='Perníkové koření';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',5 FROM ingredients WHERE id=204 AND name='Plnotučná hořčice';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',4 FROM ingredients WHERE id=84 AND name='Prášek do pečiva';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',6 FROM ingredients WHERE id=37 AND name='Sůl';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',0.7 FROM ingredients WHERE id=458 AND name='Sušená bazalka';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',5 FROM ingredients WHERE id=441 AND name='Vegeta';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'lžička',5 FROM ingredients WHERE id=243 AND name='Vinný ocet';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1 FROM ingredients WHERE id=30 AND name='Bílé víno';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1 FROM ingredients WHERE id=202 AND name='Černé pivo';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1 FROM ingredients WHERE id=31 AND name='Drůbeží vývar';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1.03 FROM ingredients WHERE id=82 AND name='Mléko';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',0.91 FROM ingredients WHERE id=65 AND name='Olivový olej';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1 FROM ingredients WHERE id=461 AND name='Rum tuzemský';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1 FROM ingredients WHERE id=78 AND name='Smetana';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1 FROM ingredients WHERE id=177 AND name='Smetana ke šlehání';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1 FROM ingredients WHERE id=119 AND name='Smetana na vaření 12 %';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1.16 FROM ingredients WHERE id=251 AND name='Sójová omáčka';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1 FROM ingredients WHERE id=457 AND name='Světlé pivo';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1 FROM ingredients WHERE id=143 AND name='Voda';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1 FROM ingredients WHERE id=43 AND name='Vývar';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1 FROM ingredients WHERE id=195 AND name='Zakysaná smetana';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'ml',1 FROM ingredients WHERE id=439 AND name='Zeleninový vývar';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'plátek',28 FROM ingredients WHERE id=455 AND name='Bílý toastový chléb';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'plátek',45 FROM ingredients WHERE id=152 AND name='Chléb';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'plátek',150 FROM ingredients WHERE id=271 AND name='Hovězí roštěná';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'plátek',150 FROM ingredients WHERE id=114 AND name='Kuřecí prsa';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'plátek',10 FROM ingredients WHERE id=85 AND name='Máslo';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'plátek',20 FROM ingredients WHERE id=209 AND name='Plátkový sýr';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'plátek',160 FROM ingredients WHERE id=172 AND name='Vepřová krkovice';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'plátek',18 FROM ingredients WHERE id=223 AND name='Vepřová šunka';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'špetka',0.25 FROM ingredients WHERE id=38 AND name='Černý pepř';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'špetka',0.4 FROM ingredients WHERE id=102 AND name='Cukr';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'špetka',0.2 FROM ingredients WHERE id=262 AND name='Hřebíček';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'špetka',0.2 FROM ingredients WHERE id=248 AND name='Kari koření';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'špetka',0.2 FROM ingredients WHERE id=261 AND name='Mletá skořice';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'špetka',0.4 FROM ingredients WHERE id=37 AND name='Sůl';
INSERT IGNORE INTO nutrition_weights SELECT id,0,'stroužek',4 FROM ingredients WHERE id=69 AND name='Česnek';
INSERT IGNORE INTO nutrition_weights SELECT id,1,'',5 FROM ingredients WHERE id=72 AND name='Bazalka' AND EXISTS (SELECT 1 FROM recipes WHERE id=1 AND title='Pappardelle s pečenými rajčaty');
INSERT IGNORE INTO nutrition_weights SELECT id,1,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=1 AND title='Pappardelle s pečenými rajčaty');
INSERT IGNORE INTO nutrition_weights SELECT id,2,'',10 FROM ingredients WHERE id=85 AND name='Máslo' AND EXISTS (SELECT 1 FROM recipes WHERE id=2 AND title='Nadýchané lívance s ovocem');
INSERT IGNORE INTO nutrition_weights SELECT id,2,'',50 FROM ingredients WHERE id=86 AND name='Maliny' AND EXISTS (SELECT 1 FROM recipes WHERE id=2 AND title='Nadýchané lívance s ovocem');
INSERT IGNORE INTO nutrition_weights SELECT id,2,'',50 FROM ingredients WHERE id=87 AND name='Borůvky' AND EXISTS (SELECT 1 FROM recipes WHERE id=2 AND title='Nadýchané lívance s ovocem');
INSERT IGNORE INTO nutrition_weights SELECT id,2,'',30 FROM ingredients WHERE id=88 AND name='Javorový sirup' AND EXISTS (SELECT 1 FROM recipes WHERE id=2 AND title='Nadýchané lívance s ovocem');
INSERT IGNORE INTO nutrition_weights SELECT id,3,'',10 FROM ingredients WHERE id=76 AND name='Čerstvý zázvor' AND EXISTS (SELECT 1 FROM recipes WHERE id=3 AND title='Dýňový krém se zázvorem');
INSERT IGNORE INTO nutrition_weights SELECT id,3,'',14 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=3 AND title='Dýňový krém se zázvorem');
INSERT IGNORE INTO nutrition_weights SELECT id,3,'',15 FROM ingredients WHERE id=80 AND name='Dýňová semínka' AND EXISTS (SELECT 1 FROM recipes WHERE id=3 AND title='Dýňový krém se zázvorem');
INSERT IGNORE INTO nutrition_weights SELECT id,4,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=4 AND title='Kuřecí salát s avokádem');
INSERT IGNORE INTO nutrition_weights SELECT id,5,'',80 FROM ingredients WHERE id=93 AND name='Rybízová marmeláda' AND EXISTS (SELECT 1 FROM recipes WHERE id=5 AND title='Linecké cukroví');
INSERT IGNORE INTO nutrition_weights SELECT id,7,'',20 FROM ingredients WHERE id=103 AND name='Vanilkový cukr' AND EXISTS (SELECT 1 FROM recipes WHERE id=7 AND title='Vanilkové rohlíčky');
INSERT IGNORE INTO nutrition_weights SELECT id,8,'',25 FROM ingredients WHERE id=53 AND name='Mouka' AND EXISTS (SELECT 1 FROM recipes WHERE id=8 AND title='Smažený kapr se salátem');
INSERT IGNORE INTO nutrition_weights SELECT id,8,'',45 FROM ingredients WHERE id=55 AND name='Strouhanka' AND EXISTS (SELECT 1 FROM recipes WHERE id=8 AND title='Smažený kapr se salátem');
INSERT IGNORE INTO nutrition_weights SELECT id,8,'',25 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=8 AND title='Smažený kapr se salátem');
INSERT IGNORE INTO nutrition_weights SELECT id,8,'',25 FROM ingredients WHERE id=57 AND name='Citron' AND EXISTS (SELECT 1 FROM recipes WHERE id=8 AND title='Smažený kapr se salátem');
INSERT IGNORE INTO nutrition_weights SELECT id,8,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=8 AND title='Smažený kapr se salátem');
INSERT IGNORE INTO nutrition_weights SELECT id,9,'',2 FROM ingredients WHERE id=35 AND name='Rozmarýn' AND EXISTS (SELECT 1 FROM recipes WHERE id=9 AND title='Panenka s rozmarýnovými bramborami');
INSERT IGNORE INTO nutrition_weights SELECT id,9,'',15 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=9 AND title='Panenka s rozmarýnovými bramborami');
INSERT IGNORE INTO nutrition_weights SELECT id,9,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=9 AND title='Panenka s rozmarýnovými bramborami');
INSERT IGNORE INTO nutrition_weights SELECT id,10,'',25 FROM ingredients WHERE id=44 AND name='Sádlo' AND EXISTS (SELECT 1 FROM recipes WHERE id=10 AND title='Hovězí guláš s knedlíkem');
INSERT IGNORE INTO nutrition_weights SELECT id,10,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=10 AND title='Hovězí guláš s knedlíkem');
INSERT IGNORE INTO nutrition_weights SELECT id,10,'',450 FROM ingredients WHERE id=46 AND name='Houskový knedlík' AND EXISTS (SELECT 1 FROM recipes WHERE id=10 AND title='Hovězí guláš s knedlíkem');
INSERT IGNORE INTO nutrition_weights SELECT id,11,'',2 FROM ingredients WHERE id=35 AND name='Rozmarýn' AND EXISTS (SELECT 1 FROM recipes WHERE id=11 AND title='Alsaské krůtí závitky se sýrem a žampiony');
INSERT IGNORE INTO nutrition_weights SELECT id,11,'',2 FROM ingredients WHERE id=36 AND name='Tymián' AND EXISTS (SELECT 1 FROM recipes WHERE id=11 AND title='Alsaské krůtí závitky se sýrem a žampiony');
INSERT IGNORE INTO nutrition_weights SELECT id,11,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=11 AND title='Alsaské krůtí závitky se sýrem a žampiony');
INSERT IGNORE INTO nutrition_weights SELECT id,11,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=11 AND title='Alsaské krůtí závitky se sýrem a žampiony');
INSERT IGNORE INTO nutrition_weights SELECT id,11,'',10 FROM ingredients WHERE id=39 AND name='Škrob' AND EXISTS (SELECT 1 FROM recipes WHERE id=11 AND title='Alsaské krůtí závitky se sýrem a žampiony');
INSERT IGNORE INTO nutrition_weights SELECT id,12,'',12 FROM ingredients WHERE id=55 AND name='Strouhanka' AND EXISTS (SELECT 1 FROM recipes WHERE id=12 AND title='Šunkofleky s uzeným masem');
INSERT IGNORE INTO nutrition_weights SELECT id,12,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=12 AND title='Šunkofleky s uzeným masem');
INSERT IGNORE INTO nutrition_weights SELECT id,13,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=13 AND title='Těstoviny s kuřecím masem v sýrové omáčce');
INSERT IGNORE INTO nutrition_weights SELECT id,13,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=13 AND title='Těstoviny s kuřecím masem v sýrové omáčce');
INSERT IGNORE INTO nutrition_weights SELECT id,13,'',15 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=13 AND title='Těstoviny s kuřecím masem v sýrové omáčce');
INSERT IGNORE INTO nutrition_weights SELECT id,15,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=15 AND title='Štěpánská omáčka s párky a vejci');
INSERT IGNORE INTO nutrition_weights SELECT id,16,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=16 AND title='Pečená kachna na kmíně a cibuli');
INSERT IGNORE INTO nutrition_weights SELECT id,16,'',2 FROM ingredients WHERE id=141 AND name='Kmín' AND EXISTS (SELECT 1 FROM recipes WHERE id=16 AND title='Pečená kachna na kmíně a cibuli');
INSERT IGNORE INTO nutrition_weights SELECT id,16,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=16 AND title='Pečená kachna na kmíně a cibuli');
INSERT IGNORE INTO nutrition_weights SELECT id,16,'',0 FROM ingredients WHERE id=143 AND name='Voda' AND EXISTS (SELECT 1 FROM recipes WHERE id=16 AND title='Pečená kachna na kmíně a cibuli');
INSERT IGNORE INTO nutrition_weights SELECT id,17,'',10 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=17 AND title='Domácí trdelník z trouby se skořicovým cukrem');
INSERT IGNORE INTO nutrition_weights SELECT id,18,'',20 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=18 AND title='Topinky s kuřecí směsí, lečem a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,18,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=18 AND title='Topinky s kuřecí směsí, lečem a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,18,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=18 AND title='Topinky s kuřecí směsí, lečem a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,18,'',0 FROM ingredients WHERE id=143 AND name='Voda' AND EXISTS (SELECT 1 FROM recipes WHERE id=18 AND title='Topinky s kuřecí směsí, lečem a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,19,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=19 AND title='Domácí paštika z husích jater se zeleným pepřem');
INSERT IGNORE INTO nutrition_weights SELECT id,19,'',2 FROM ingredients WHERE id=171 AND name='Celý zelený pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=19 AND title='Domácí paštika z husích jater se zeleným pepřem');
INSERT IGNORE INTO nutrition_weights SELECT id,20,'',10 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=20 AND title='Zapečená vepřová krkovička s lečem, slaninou a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,20,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=20 AND title='Zapečená vepřová krkovička s lečem, slaninou a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,20,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=20 AND title='Zapečená vepřová krkovička s lečem, slaninou a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,20,'',5 FROM ingredients WHERE id=181 AND name='Grilovací koření' AND EXISTS (SELECT 1 FROM recipes WHERE id=20 AND title='Zapečená vepřová krkovička s lečem, slaninou a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,21,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=21 AND title='Hovězí svíčková na smetaně s brusinkami');
INSERT IGNORE INTO nutrition_weights SELECT id,21,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=21 AND title='Hovězí svíčková na smetaně s brusinkami');
INSERT IGNORE INTO nutrition_weights SELECT id,21,'',500 FROM ingredients WHERE id=191 AND name='Masový vývar' AND EXISTS (SELECT 1 FROM recipes WHERE id=21 AND title='Hovězí svíčková na smetaně s brusinkami');
INSERT IGNORE INTO nutrition_weights SELECT id,21,'',15 FROM ingredients WHERE id=102 AND name='Cukr' AND EXISTS (SELECT 1 FROM recipes WHERE id=21 AND title='Hovězí svíčková na smetaně s brusinkami');
INSERT IGNORE INTO nutrition_weights SELECT id,21,'',15 FROM ingredients WHERE id=25 AND name='Citronová šťáva' AND EXISTS (SELECT 1 FROM recipes WHERE id=21 AND title='Hovězí svíčková na smetaně s brusinkami');
INSERT IGNORE INTO nutrition_weights SELECT id,21,'',40 FROM ingredients WHERE id=198 AND name='Brusinky' AND EXISTS (SELECT 1 FROM recipes WHERE id=21 AND title='Hovězí svíčková na smetaně s brusinkami');
INSERT IGNORE INTO nutrition_weights SELECT id,21,'',40 FROM ingredients WHERE id=199 AND name='Šlehačka' AND EXISTS (SELECT 1 FROM recipes WHERE id=21 AND title='Hovězí svíčková na smetaně s brusinkami');
INSERT IGNORE INTO nutrition_weights SELECT id,23,'',30 FROM ingredients WHERE id=81 AND name='Hladká mouka' AND EXISTS (SELECT 1 FROM recipes WHERE id=23 AND title='Kuřecí prsa s ananasem, jogurtem a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,23,'',20 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=23 AND title='Kuřecí prsa s ananasem, jogurtem a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,23,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=23 AND title='Kuřecí prsa s ananasem, jogurtem a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,23,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=23 AND title='Kuřecí prsa s ananasem, jogurtem a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,24,'',2 FROM ingredients WHERE id=219 AND name='Římský kmín' AND EXISTS (SELECT 1 FROM recipes WHERE id=24 AND title='Srbská pleskavica na grilu z hovězího a skopového masa');
INSERT IGNORE INTO nutrition_weights SELECT id,24,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=24 AND title='Srbská pleskavica na grilu z hovězího a skopového masa');
INSERT IGNORE INTO nutrition_weights SELECT id,24,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=24 AND title='Srbská pleskavica na grilu z hovězího a skopového masa');
INSERT IGNORE INTO nutrition_weights SELECT id,24,'',3 FROM ingredients WHERE id=222 AND name='Směs koření' AND EXISTS (SELECT 1 FROM recipes WHERE id=24 AND title='Srbská pleskavica na grilu z hovězího a skopového masa');
INSERT IGNORE INTO nutrition_weights SELECT id,25,'',0.5 FROM ingredients WHERE id=226 AND name='Bílý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=25 AND title='Šunková pěna na jednohubky a chlebíčky');
INSERT IGNORE INTO nutrition_weights SELECT id,25,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=25 AND title='Šunková pěna na jednohubky a chlebíčky');
INSERT IGNORE INTO nutrition_weights SELECT id,26,'',15 FROM ingredients WHERE id=85 AND name='Máslo' AND EXISTS (SELECT 1 FROM recipes WHERE id=26 AND title='Zapečená kolínka s gothajem a vejci');
INSERT IGNORE INTO nutrition_weights SELECT id,26,'',1 FROM ingredients WHERE id=233 AND name='Majoránka' AND EXISTS (SELECT 1 FROM recipes WHERE id=26 AND title='Zapečená kolínka s gothajem a vejci');
INSERT IGNORE INTO nutrition_weights SELECT id,26,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=26 AND title='Zapečená kolínka s gothajem a vejci');
INSERT IGNORE INTO nutrition_weights SELECT id,26,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=26 AND title='Zapečená kolínka s gothajem a vejci');
INSERT IGNORE INTO nutrition_weights SELECT id,27,'',12 FROM ingredients WHERE id=53 AND name='Mouka' AND EXISTS (SELECT 1 FROM recipes WHERE id=27 AND title='Šneci z listového těsta se šunkou a dijonskou hořčicí');
INSERT IGNORE INTO nutrition_weights SELECT id,27,'',30 FROM ingredients WHERE id=238 AND name='Mandle' AND EXISTS (SELECT 1 FROM recipes WHERE id=27 AND title='Šneci z listového těsta se šunkou a dijonskou hořčicí');
INSERT IGNORE INTO nutrition_weights SELECT id,28,'',25 FROM ingredients WHERE id=102 AND name='Cukr' AND EXISTS (SELECT 1 FROM recipes WHERE id=28 AND title='Rajská omáčka z čerstvých rajčat s hovězím masem');
INSERT IGNORE INTO nutrition_weights SELECT id,28,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=28 AND title='Rajská omáčka z čerstvých rajčat s hovězím masem');
INSERT IGNORE INTO nutrition_weights SELECT id,28,'',25 FROM ingredients WHERE id=85 AND name='Máslo' AND EXISTS (SELECT 1 FROM recipes WHERE id=28 AND title='Rajská omáčka z čerstvých rajčat s hovězím masem');
INSERT IGNORE INTO nutrition_weights SELECT id,28,'',15 FROM ingredients WHERE id=240 AND name='Slunečnicový olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=28 AND title='Rajská omáčka z čerstvých rajčat s hovězím masem');
INSERT IGNORE INTO nutrition_weights SELECT id,28,'',35 FROM ingredients WHERE id=81 AND name='Hladká mouka' AND EXISTS (SELECT 1 FROM recipes WHERE id=28 AND title='Rajská omáčka z čerstvých rajčat s hovězím masem');
INSERT IGNORE INTO nutrition_weights SELECT id,28,'',0 FROM ingredients WHERE id=143 AND name='Voda' AND EXISTS (SELECT 1 FROM recipes WHERE id=28 AND title='Rajská omáčka z čerstvých rajčat s hovězím masem');
INSERT IGNORE INTO nutrition_weights SELECT id,29,'',60 FROM ingredients WHERE id=63 AND name='Listový salát' AND EXISTS (SELECT 1 FROM recipes WHERE id=29 AND title='Carpaccio z pečené červené řepy s pomerančem');
INSERT IGNORE INTO nutrition_weights SELECT id,29,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=29 AND title='Carpaccio z pečené červené řepy s pomerančem');
INSERT IGNORE INTO nutrition_weights SELECT id,29,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=29 AND title='Carpaccio z pečené červené řepy s pomerančem');
INSERT IGNORE INTO nutrition_weights SELECT id,29,'',0 FROM ingredients WHERE id=143 AND name='Voda' AND EXISTS (SELECT 1 FROM recipes WHERE id=29 AND title='Carpaccio z pečené červené řepy s pomerančem');
INSERT IGNORE INTO nutrition_weights SELECT id,31,'',10 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=31 AND title='Broskvové řezy se zakysanou smetanou a kakaem');
INSERT IGNORE INTO nutrition_weights SELECT id,31,'',10 FROM ingredients WHERE id=246 AND name='Hrubá mouka' AND EXISTS (SELECT 1 FROM recipes WHERE id=31 AND title='Broskvové řezy se zakysanou smetanou a kakaem');
INSERT IGNORE INTO nutrition_weights SELECT id,31,'',20 FROM ingredients WHERE id=91 AND name='Moučkový cukr' AND EXISTS (SELECT 1 FROM recipes WHERE id=31 AND title='Broskvové řezy se zakysanou smetanou a kakaem');
INSERT IGNORE INTO nutrition_weights SELECT id,31,'',10 FROM ingredients WHERE id=96 AND name='Kakao' AND EXISTS (SELECT 1 FROM recipes WHERE id=31 AND title='Broskvové řezy se zakysanou smetanou a kakaem');
INSERT IGNORE INTO nutrition_weights SELECT id,32,'',5 FROM ingredients WHERE id=181 AND name='Grilovací koření' AND EXISTS (SELECT 1 FROM recipes WHERE id=32 AND title='Kuře zapečené s bramborami, slaninou a nivou');
INSERT IGNORE INTO nutrition_weights SELECT id,32,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=32 AND title='Kuře zapečené s bramborami, slaninou a nivou');
INSERT IGNORE INTO nutrition_weights SELECT id,32,'',25 FROM ingredients WHERE id=85 AND name='Máslo' AND EXISTS (SELECT 1 FROM recipes WHERE id=32 AND title='Kuře zapečené s bramborami, slaninou a nivou');
INSERT IGNORE INTO nutrition_weights SELECT id,33,'',20 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=33 AND title='Pečená krůtí stehna na cibuli a majoránce');
INSERT IGNORE INTO nutrition_weights SELECT id,33,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=33 AND title='Pečená krůtí stehna na cibuli a majoránce');
INSERT IGNORE INTO nutrition_weights SELECT id,33,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=33 AND title='Pečená krůtí stehna na cibuli a majoránce');
INSERT IGNORE INTO nutrition_weights SELECT id,34,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=34 AND title='Kuřecí nudličky na žampionech se smetanou a pórkem');
INSERT IGNORE INTO nutrition_weights SELECT id,34,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=34 AND title='Kuřecí nudličky na žampionech se smetanou a pórkem');
INSERT IGNORE INTO nutrition_weights SELECT id,35,'',5 FROM ingredients WHERE id=254 AND name='Petrželová nať' AND EXISTS (SELECT 1 FROM recipes WHERE id=35 AND title='Krevety na česneku s tymiánem a petrželkou');
INSERT IGNORE INTO nutrition_weights SELECT id,35,'',2 FROM ingredients WHERE id=36 AND name='Tymián' AND EXISTS (SELECT 1 FROM recipes WHERE id=35 AND title='Krevety na česneku s tymiánem a petrželkou');
INSERT IGNORE INTO nutrition_weights SELECT id,35,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=35 AND title='Krevety na česneku s tymiánem a petrželkou');
INSERT IGNORE INTO nutrition_weights SELECT id,36,'',25 FROM ingredients WHERE id=81 AND name='Hladká mouka' AND EXISTS (SELECT 1 FROM recipes WHERE id=36 AND title='Hovězí roštěná na žampionech v pomalém hrnci');
INSERT IGNORE INTO nutrition_weights SELECT id,36,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=36 AND title='Hovězí roštěná na žampionech v pomalém hrnci');
INSERT IGNORE INTO nutrition_weights SELECT id,36,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=36 AND title='Hovězí roštěná na žampionech v pomalém hrnci');
INSERT IGNORE INTO nutrition_weights SELECT id,37,'',10 FROM ingredients WHERE id=243 AND name='Vinný ocet' AND EXISTS (SELECT 1 FROM recipes WHERE id=37 AND title='Salát z řapíkatého celeru se sýrem a kyselými okurkami');
INSERT IGNORE INTO nutrition_weights SELECT id,38,'',1 FROM ingredients WHERE id=233 AND name='Majoránka' AND EXISTS (SELECT 1 FROM recipes WHERE id=38 AND title='Chleba ve vajíčku s majoránkou a hořčicí');
INSERT IGNORE INTO nutrition_weights SELECT id,38,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=38 AND title='Chleba ve vajíčku s majoránkou a hořčicí');
INSERT IGNORE INTO nutrition_weights SELECT id,38,'',22 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=38 AND title='Chleba ve vajíčku s majoránkou a hořčicí');
INSERT IGNORE INTO nutrition_weights SELECT id,38,'',12 FROM ingredients WHERE id=204 AND name='Plnotučná hořčice' AND EXISTS (SELECT 1 FROM recipes WHERE id=38 AND title='Chleba ve vajíčku s majoránkou a hořčicí');
INSERT IGNORE INTO nutrition_weights SELECT id,40,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=40 AND title='Listový špenát na šalotce a česneku');
INSERT IGNORE INTO nutrition_weights SELECT id,40,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=40 AND title='Listový špenát na šalotce a česneku');
INSERT IGNORE INTO nutrition_weights SELECT id,42,'',10 FROM ingredients WHERE id=76 AND name='Čerstvý zázvor' AND EXISTS (SELECT 1 FROM recipes WHERE id=42 AND title='Melounový koktejl s limetkou a zázvorem');
INSERT IGNORE INTO nutrition_weights SELECT id,43,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=43 AND title='Zapečený lilek s mozzarellou, rajčaty a bazalkou');
INSERT IGNORE INTO nutrition_weights SELECT id,43,'',5 FROM ingredients WHERE id=72 AND name='Bazalka' AND EXISTS (SELECT 1 FROM recipes WHERE id=43 AND title='Zapečený lilek s mozzarellou, rajčaty a bazalkou');
INSERT IGNORE INTO nutrition_weights SELECT id,44,'',100 FROM ingredients WHERE id=156 AND name='Tvrdý sýr' AND EXISTS (SELECT 1 FROM recipes WHERE id=44 AND title='Smažené žampiony plněné šunkou a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,44,'',60 FROM ingredients WHERE id=55 AND name='Strouhanka' AND EXISTS (SELECT 1 FROM recipes WHERE id=44 AND title='Smažené žampiony plněné šunkou a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,44,'',35 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=44 AND title='Smažené žampiony plněné šunkou a sýrem');
INSERT IGNORE INTO nutrition_weights SELECT id,46,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=46 AND title='Slaný závin z listového těsta se šunkou a žampiony');
INSERT IGNORE INTO nutrition_weights SELECT id,46,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=46 AND title='Slaný závin z listového těsta se šunkou a žampiony');
INSERT IGNORE INTO nutrition_weights SELECT id,46,'',1 FROM ingredients WHERE id=269 AND name='Oregano' AND EXISTS (SELECT 1 FROM recipes WHERE id=46 AND title='Slaný závin z listového těsta se šunkou a žampiony');
INSERT IGNORE INTO nutrition_weights SELECT id,48,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=48 AND title='Kuře pečené na másle s bramborovou kaší');
INSERT IGNORE INTO nutrition_weights SELECT id,48,'',5 FROM ingredients WHERE id=181 AND name='Grilovací koření' AND EXISTS (SELECT 1 FROM recipes WHERE id=48 AND title='Kuře pečené na másle s bramborovou kaší');
INSERT IGNORE INTO nutrition_weights SELECT id,48,'',0 FROM ingredients WHERE id=143 AND name='Voda' AND EXISTS (SELECT 1 FROM recipes WHERE id=48 AND title='Kuře pečené na másle s bramborovou kaší');
INSERT IGNORE INTO nutrition_weights SELECT id,49,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=49 AND title='Zeleninový vývar s parmazánovými knedlíčky');
INSERT IGNORE INTO nutrition_weights SELECT id,49,'',0.5 FROM ingredients WHERE id=226 AND name='Bílý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=49 AND title='Zeleninový vývar s parmazánovými knedlíčky');
INSERT IGNORE INTO nutrition_weights SELECT id,49,'',5 FROM ingredients WHERE id=254 AND name='Petrželová nať' AND EXISTS (SELECT 1 FROM recipes WHERE id=49 AND title='Zeleninový vývar s parmazánovými knedlíčky');
INSERT IGNORE INTO nutrition_weights SELECT id,50,'',35 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=50 AND title='Kuřecí řízky v česnekové marinádě s kari');
INSERT IGNORE INTO nutrition_weights SELECT id,51,'',5 FROM ingredients WHERE id=181 AND name='Grilovací koření' AND EXISTS (SELECT 1 FROM recipes WHERE id=51 AND title='Kuřecí kapsy se šunkou a sýrem z pomalého hrnce');
INSERT IGNORE INTO nutrition_weights SELECT id,51,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=51 AND title='Kuřecí kapsy se šunkou a sýrem z pomalého hrnce');
INSERT IGNORE INTO nutrition_weights SELECT id,51,'',20 FROM ingredients WHERE id=81 AND name='Hladká mouka' AND EXISTS (SELECT 1 FROM recipes WHERE id=51 AND title='Kuřecí kapsy se šunkou a sýrem z pomalého hrnce');
INSERT IGNORE INTO nutrition_weights SELECT id,53,'',14 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=53 AND title='Zapečené penne s mletým masem, kari a smetanou');
INSERT IGNORE INTO nutrition_weights SELECT id,53,'',2 FROM ingredients WHERE id=248 AND name='Kari koření' AND EXISTS (SELECT 1 FROM recipes WHERE id=53 AND title='Zapečené penne s mletým masem, kari a smetanou');
INSERT IGNORE INTO nutrition_weights SELECT id,53,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=53 AND title='Zapečené penne s mletým masem, kari a smetanou');
INSERT IGNORE INTO nutrition_weights SELECT id,53,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=53 AND title='Zapečené penne s mletým masem, kari a smetanou');
INSERT IGNORE INTO nutrition_weights SELECT id,53,'',120 FROM ingredients WHERE id=156 AND name='Tvrdý sýr' AND EXISTS (SELECT 1 FROM recipes WHERE id=53 AND title='Zapečené penne s mletým masem, kari a smetanou');
INSERT IGNORE INTO nutrition_weights SELECT id,55,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=55 AND title='Bramborové noky s kuřecími nudličkami a smetanovým špenátem');
INSERT IGNORE INTO nutrition_weights SELECT id,55,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=55 AND title='Bramborové noky s kuřecími nudličkami a smetanovým špenátem');
INSERT IGNORE INTO nutrition_weights SELECT id,55,'',2 FROM ingredients WHERE id=248 AND name='Kari koření' AND EXISTS (SELECT 1 FROM recipes WHERE id=55 AND title='Bramborové noky s kuřecími nudličkami a smetanovým špenátem');
INSERT IGNORE INTO nutrition_weights SELECT id,55,'',5 FROM ingredients WHERE id=181 AND name='Grilovací koření' AND EXISTS (SELECT 1 FROM recipes WHERE id=55 AND title='Bramborové noky s kuřecími nudličkami a smetanovým špenátem');
INSERT IGNORE INTO nutrition_weights SELECT id,55,'',20 FROM ingredients WHERE id=85 AND name='Máslo' AND EXISTS (SELECT 1 FROM recipes WHERE id=55 AND title='Bramborové noky s kuřecími nudličkami a smetanovým špenátem');
INSERT IGNORE INTO nutrition_weights SELECT id,56,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=56 AND title='Kuřecí stehenní řízky s jablky a bramborami z jednoho pekáče');
INSERT IGNORE INTO nutrition_weights SELECT id,57,'',10 FROM ingredients WHERE id=44 AND name='Sádlo' AND EXISTS (SELECT 1 FROM recipes WHERE id=57 AND title='Hrníčková bábovka se smetanou a tyčinkou Margot');
INSERT IGNORE INTO nutrition_weights SELECT id,57,'',10 FROM ingredients WHERE id=246 AND name='Hrubá mouka' AND EXISTS (SELECT 1 FROM recipes WHERE id=57 AND title='Hrníčková bábovka se smetanou a tyčinkou Margot');
INSERT IGNORE INTO nutrition_weights SELECT id,57,'',20 FROM ingredients WHERE id=91 AND name='Moučkový cukr' AND EXISTS (SELECT 1 FROM recipes WHERE id=57 AND title='Hrníčková bábovka se smetanou a tyčinkou Margot');
INSERT IGNORE INTO nutrition_weights SELECT id,58,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=58 AND title='Vepřové medailonky v šunce zapečené s nivou');
INSERT IGNORE INTO nutrition_weights SELECT id,58,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=58 AND title='Vepřové medailonky v šunce zapečené s nivou');
INSERT IGNORE INTO nutrition_weights SELECT id,59,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=59 AND title='Grilovaný pstruh s česnekem, koprem a rozmarýnem');
INSERT IGNORE INTO nutrition_weights SELECT id,59,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=59 AND title='Grilovaný pstruh s česnekem, koprem a rozmarýnem');
INSERT IGNORE INTO nutrition_weights SELECT id,59,'',2 FROM ingredients WHERE id=35 AND name='Rozmarýn' AND EXISTS (SELECT 1 FROM recipes WHERE id=59 AND title='Grilovaný pstruh s česnekem, koprem a rozmarýnem');
INSERT IGNORE INTO nutrition_weights SELECT id,59,'',5 FROM ingredients WHERE id=72 AND name='Bazalka' AND EXISTS (SELECT 1 FROM recipes WHERE id=59 AND title='Grilovaný pstruh s česnekem, koprem a rozmarýnem');
INSERT IGNORE INTO nutrition_weights SELECT id,59,'',1 FROM ingredients WHERE id=269 AND name='Oregano' AND EXISTS (SELECT 1 FROM recipes WHERE id=59 AND title='Grilovaný pstruh s česnekem, koprem a rozmarýnem');
INSERT IGNORE INTO nutrition_weights SELECT id,59,'',4 FROM ingredients WHERE id=454 AND name='Kopr' AND EXISTS (SELECT 1 FROM recipes WHERE id=59 AND title='Grilovaný pstruh s česnekem, koprem a rozmarýnem');
INSERT IGNORE INTO nutrition_weights SELECT id,61,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=61 AND title='Vajíčková pomazánka s kyselou okurkou a hořčicí');
INSERT IGNORE INTO nutrition_weights SELECT id,61,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=61 AND title='Vajíčková pomazánka s kyselou okurkou a hořčicí');
INSERT IGNORE INTO nutrition_weights SELECT id,62,'',2 FROM ingredients WHERE id=261 AND name='Mletá skořice' AND EXISTS (SELECT 1 FROM recipes WHERE id=62 AND title='Brusinkový džem s jablky a skořicí');
INSERT IGNORE INTO nutrition_weights SELECT id,63,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=63 AND title='Zapečená cibule se slaninou a sýrovou omáčkou');
INSERT IGNORE INTO nutrition_weights SELECT id,63,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=63 AND title='Zapečená cibule se slaninou a sýrovou omáčkou');
INSERT IGNORE INTO nutrition_weights SELECT id,64,'',5 FROM ingredients WHERE id=254 AND name='Petrželová nať' AND EXISTS (SELECT 1 FROM recipes WHERE id=64 AND title='Česnekové krutony s bylinkovým máslem');
INSERT IGNORE INTO nutrition_weights SELECT id,64,'',5 FROM ingredients WHERE id=72 AND name='Bazalka' AND EXISTS (SELECT 1 FROM recipes WHERE id=64 AND title='Česnekové krutony s bylinkovým máslem');
INSERT IGNORE INTO nutrition_weights SELECT id,64,'',0.5 FROM ingredients WHERE id=38 AND name='Černý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=64 AND title='Česnekové krutony s bylinkovým máslem');
INSERT IGNORE INTO nutrition_weights SELECT id,64,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=64 AND title='Česnekové krutony s bylinkovým máslem');
INSERT IGNORE INTO nutrition_weights SELECT id,65,'',0 FROM ingredients WHERE id=143 AND name='Voda' AND EXISTS (SELECT 1 FROM recipes WHERE id=65 AND title='Uzená krkovice v listovém těstě s česnekem');
INSERT IGNORE INTO nutrition_weights SELECT id,65,'',10 FROM ingredients WHERE id=81 AND name='Hladká mouka' AND EXISTS (SELECT 1 FROM recipes WHERE id=65 AND title='Uzená krkovice v listovém těstě s česnekem');
INSERT IGNORE INTO nutrition_weights SELECT id,66,'',0 FROM ingredients WHERE id=37 AND name='Sůl' AND EXISTS (SELECT 1 FROM recipes WHERE id=66 AND title='Cibulové kroužky v pivním těstíčku se šťouchanými bramborami');
INSERT IGNORE INTO nutrition_weights SELECT id,66,'',0.5 FROM ingredients WHERE id=226 AND name='Bílý pepř' AND EXISTS (SELECT 1 FROM recipes WHERE id=66 AND title='Cibulové kroužky v pivním těstíčku se šťouchanými bramborami');
INSERT IGNORE INTO nutrition_weights SELECT id,66,'',55 FROM ingredients WHERE id=50 AND name='Olej' AND EXISTS (SELECT 1 FROM recipes WHERE id=66 AND title='Cibulové kroužky v pivním těstíčku se šťouchanými bramborami');
INSERT IGNORE INTO nutrition_weights SELECT id,67,'',80 FROM ingredients WHERE id=647 AND name='Rajčatová passata' AND EXISTS (SELECT 1 FROM recipes WHERE id=67 AND title='Pizza taštičky z jogurtového těsta se šunkou a mozzarellou');
INSERT IGNORE INTO nutrition_weights SELECT id,67,'',2 FROM ingredients WHERE id=648 AND name='Koření na pizzu' AND EXISTS (SELECT 1 FROM recipes WHERE id=67 AND title='Pizza taštičky z jogurtového těsta se šunkou a mozzarellou');
INSERT IGNORE INTO nutrition_weights SELECT id,67,'',100 FROM ingredients WHERE id=223 AND name='Vepřová šunka' AND EXISTS (SELECT 1 FROM recipes WHERE id=67 AND title='Pizza taštičky z jogurtového těsta se šunkou a mozzarellou');
INSERT IGNORE INTO nutrition_weights SELECT id,67,'',125 FROM ingredients WHERE id=267 AND name='Mozzarella' AND EXISTS (SELECT 1 FROM recipes WHERE id=67 AND title='Pizza taštičky z jogurtového těsta se šunkou a mozzarellou');
INSERT IGNORE INTO nutrition_weights SELECT id,67,'',70 FROM ingredients WHERE id=646 AND name='Sterilovaná kukuřice' AND EXISTS (SELECT 1 FROM recipes WHERE id=67 AND title='Pizza taštičky z jogurtového těsta se šunkou a mozzarellou');
CREATE OR REPLACE SQL SECURITY INVOKER VIEW recipe_nutrition_items AS
SELECT t.recipe_id, COALESCE(i.name,t.name,t.ingredient) AS name,
 CASE WHEN t.quantity IS NULL THEN w.grams ELSE t.quantity * COALESCE(u.grams_per_unit,w.grams) END AS grams,
 w.grams IS NOT NULL AS estimated, t.quantity IS NULL AS unspecified,
 i.kcal_per_100g,i.protein_per_100g,i.fat_per_100g,i.carbs_per_100g,i.fiber_per_100g
FROM recipe_ingredients t
LEFT JOIN ingredients i ON i.id=t.ingredient_id
LEFT JOIN units u ON u.code=t.unit
LEFT JOIN nutrition_weights w ON w.ingredient_id=i.id
 AND w.recipe_id=IF(t.quantity IS NULL,t.recipe_id,0)
 AND BINARY w.unit_code=BINARY COALESCE(t.unit,'');

CREATE OR REPLACE SQL SECURITY INVOKER VIEW recipe_nutrition_totals AS
SELECT r.id AS recipe_id, IF(r.nutrition_batch=0 AND r.servings>0,r.servings,NULL) AS portions,
 r.kcal_override IS NOT NULL AS is_manual,
 COUNT(*)-COUNT(n.grams*n.kcal_per_100g) AS missing,
 SUM(n.estimated) AS estimated, SUM(n.unspecified) AS unspecified,
 COALESCE(r.kcal_override,IF(COUNT(n.grams*n.kcal_per_100g)=COUNT(*),SUM(n.grams*n.kcal_per_100g)/100,NULL)) AS kcal,
 IF(COUNT(n.grams*n.protein_per_100g)=COUNT(*),SUM(n.grams*n.protein_per_100g)/100,NULL) AS protein,
 IF(COUNT(n.grams*n.fat_per_100g)=COUNT(*),SUM(n.grams*n.fat_per_100g)/100,NULL) AS fat,
 IF(COUNT(n.grams*n.carbs_per_100g)=COUNT(*),SUM(n.grams*n.carbs_per_100g)/100,NULL) AS carbs,
 IF(COUNT(n.grams*n.fiber_per_100g)=COUNT(*),SUM(n.grams*n.fiber_per_100g)/100,NULL) AS fiber
FROM recipes r LEFT JOIN recipe_nutrition_items n ON n.recipe_id=r.id
GROUP BY r.id,r.nutrition_batch,r.servings,r.kcal_override;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW recipe_nutrition AS
SELECT t.*, ROUND(kcal) AS kcal_total, ROUND(kcal/portions) AS kcal_per_serving
FROM recipe_nutrition_totals t;

-- 030 | Store only validated filenames owned by this row. Keep legacy and shared paths.
START TRANSACTION;

UPDATE recipes SET image_path = SUBSTRING_INDEX(image_path, '/', -1)
WHERE id > 0 AND image_path LIKE 'data/recipes/%'
 AND BINARY image_path = BINARY CONCAT('data/recipes/', id DIV 1000, '/', id, '/', SUBSTRING_INDEX(image_path, '/', -1))
 AND BINARY SUBSTRING_INDEX(image_path, '/', -1) = BINARY LOWER(SUBSTRING_INDEX(image_path, '/', -1))
 AND SUBSTRING_INDEX(image_path, '/', -1) REGEXP '^([a-f0-9]{32}[.](jpg|webp)|[a-z0-9][a-z0-9-]{0,79}-[a-f0-9]{12}[.]webp)$';

UPDATE recipe_photos SET image_path = SUBSTRING_INDEX(image_path, '/', -1)
WHERE recipe_id > 0 AND image_path LIKE 'data/recipes/%'
 AND BINARY image_path = BINARY CONCAT('data/recipes/', recipe_id DIV 1000, '/', recipe_id, '/', SUBSTRING_INDEX(image_path, '/', -1))
 AND BINARY SUBSTRING_INDEX(image_path, '/', -1) = BINARY LOWER(SUBSTRING_INDEX(image_path, '/', -1))
 AND SUBSTRING_INDEX(image_path, '/', -1) REGEXP '^([a-f0-9]{32}[.](jpg|webp)|[a-z0-9][a-z0-9-]{0,79}-[a-f0-9]{12}[.]webp)$';

UPDATE recipe_revisions SET image_path = SUBSTRING_INDEX(image_path, '/', -1)
WHERE recipe_id > 0 AND image_path LIKE 'data/recipes/%'
 AND BINARY image_path = BINARY CONCAT('data/recipes/', recipe_id DIV 1000, '/', recipe_id, '/', SUBSTRING_INDEX(image_path, '/', -1))
 AND BINARY SUBSTRING_INDEX(image_path, '/', -1) = BINARY LOWER(SUBSTRING_INDEX(image_path, '/', -1))
 AND SUBSTRING_INDEX(image_path, '/', -1) REGEXP '^([a-f0-9]{32}[.](jpg|webp)|[a-z0-9][a-z0-9-]{0,79}-[a-f0-9]{12}[.]webp)$';

UPDATE ingredients SET image_path = SUBSTRING_INDEX(image_path, '/', -1)
WHERE id > 0 AND image_path LIKE 'data/ingredients/%'
 AND BINARY image_path = BINARY CONCAT('data/ingredients/', id DIV 1000, '/', id, '/', SUBSTRING_INDEX(image_path, '/', -1))
 AND BINARY SUBSTRING_INDEX(image_path, '/', -1) = BINARY LOWER(SUBSTRING_INDEX(image_path, '/', -1))
 AND SUBSTRING_INDEX(image_path, '/', -1) REGEXP '^([a-f0-9]{32}[.](jpg|webp)|[a-z0-9][a-z0-9-]{0,79}-[a-f0-9]{12}[.]webp)$';

UPDATE categories SET image_path = SUBSTRING_INDEX(image_path, '/', -1)
WHERE id > 0 AND image_path LIKE 'data/categories/%'
 AND BINARY image_path = BINARY CONCAT('data/categories/', id DIV 1000, '/', id, '/', SUBSTRING_INDEX(image_path, '/', -1))
 AND BINARY SUBSTRING_INDEX(image_path, '/', -1) = BINARY LOWER(SUBSTRING_INDEX(image_path, '/', -1))
 AND SUBSTRING_INDEX(image_path, '/', -1) REGEXP '^([a-f0-9]{32}[.](jpg|webp)|[a-z0-9][a-z0-9-]{0,79}-[a-f0-9]{12}[.]webp)$';

UPDATE articles SET image_path = SUBSTRING_INDEX(image_path, '/', -1)
WHERE id > 0 AND image_path LIKE 'data/articles/%'
 AND BINARY image_path = BINARY CONCAT('data/articles/', id DIV 1000, '/', id, '/', SUBSTRING_INDEX(image_path, '/', -1))
 AND BINARY SUBSTRING_INDEX(image_path, '/', -1) = BINARY LOWER(SUBSTRING_INDEX(image_path, '/', -1))
 AND SUBSTRING_INDEX(image_path, '/', -1) REGEXP '^([a-f0-9]{32}[.](jpg|webp)|[a-z0-9][a-z0-9-]{0,79}-[a-f0-9]{12}[.]webp)$';

UPDATE articles SET share_path = SUBSTRING_INDEX(share_path, '/', -1)
WHERE id > 0 AND share_path LIKE 'data/articles/%'
 AND BINARY share_path = BINARY CONCAT('data/articles/', id DIV 1000, '/', id, '/', SUBSTRING_INDEX(share_path, '/', -1))
 AND BINARY SUBSTRING_INDEX(share_path, '/', -1) = BINARY LOWER(SUBSTRING_INDEX(share_path, '/', -1))
 AND SUBSTRING_INDEX(share_path, '/', -1) REGEXP '^([a-f0-9]{32}[.](jpg|webp)|[a-z0-9][a-z0-9-]{0,79}-[a-f0-9]{12}[.]webp)$';

COMMIT;

-- 031 | Stable article addresses, including redirects from the original slug-id format.
SET @seed_article_paths = NOT EXISTS (
	SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'article_paths'
);
CREATE TABLE IF NOT EXISTS article_paths (
	slug VARCHAR(180) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
	article_id INT UNSIGNED NOT NULL,
	KEY article_paths_owner (article_id),
	CONSTRAINT article_paths_owner_fk FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO article_paths (slug, article_id)
SELECT CONCAT(slug, '-', id), id FROM articles WHERE @seed_article_paths AND slug IS NOT NULL AND slug <> '';

-- Preserve valid slugs. Only old missing or conflicting addresses need a fallback.
UPDATE articles a
LEFT JOIN articles older ON older.slug = a.slug AND older.id < a.id
LEFT JOIN article_paths p ON p.slug = CONVERT(a.slug USING ascii) COLLATE ascii_bin AND p.article_id <> a.id
SET a.slug = CONCAT('clanek-', LEFT(SHA2(CONCAT(a.id, '-', a.title), 256), 16))
WHERE a.slug IS NULL OR a.slug = '' OR older.id IS NOT NULL OR p.article_id IS NOT NULL;

SET @ddl = IF(EXISTS (
	SELECT 1 FROM information_schema.STATISTICS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articles' AND INDEX_NAME = 'articles_unique_slug'
), 'DO 0', 'ALTER TABLE articles ADD UNIQUE KEY articles_unique_slug (slug)');
PREPARE db_update FROM @ddl;
EXECUTE db_update;
DEALLOCATE PREPARE db_update;

INSERT IGNORE INTO article_paths (slug, article_id)
SELECT slug, id FROM articles WHERE slug IS NOT NULL;

-- 032 | Previous public recipe slugs point to the owner, never to another redirect.
CREATE TABLE IF NOT EXISTS recipe_redirects (
	slug VARCHAR(160) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
	recipe_id INT UNSIGNED NOT NULL,
	KEY recipe_redirect_owner (recipe_id),
	CONSTRAINT recipe_redirect_owner_fk FOREIGN KEY (recipe_id) REFERENCES recipes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Restore approved renames only. Never take over an active or ambiguous address.
-- RecipeRevisionRepository writes compact JSON with the slug before nested items.
-- Read only that scalar prefix on hosts without native JSON functions.
INSERT IGNORE INTO recipe_redirects (slug, recipe_id)
SELECT history.old_slug, MIN(history.recipe_id)
FROM (
	SELECT v.recipe_id,
		SUBSTRING_INDEX(SUBSTRING(v.original, LOCATE('"slug":"', v.original) + 8), '"', 1) AS old_slug,
		SUBSTRING_INDEX(SUBSTRING(v.proposal, LOCATE('"slug":"', v.proposal) + 8), '"', 1) AS new_slug
	FROM recipe_revisions v
	JOIN recipes r ON r.id = v.recipe_id
	WHERE v.status = 'approved'
		AND v.original REGEXP '^[{]([^{}]*,)?"slug":"[a-z0-9]+(-[a-z0-9]+)*"[,}]' AND RIGHT(v.original, 1) = '}'
		AND v.proposal REGEXP '^[{]([^{}]*,)?"slug":"[a-z0-9]+(-[a-z0-9]+)*"[,}]' AND RIGHT(v.proposal, 1) = '}'
) history
WHERE history.old_slug <> history.new_slug
	AND history.old_slug REGEXP '^[a-z0-9]+(-[a-z0-9]+)*$'
	AND BINARY history.old_slug = BINARY LOWER(history.old_slug)
	AND CHAR_LENGTH(history.old_slug) <= 160
	AND NOT EXISTS (SELECT 1 FROM recipes current_recipe
		WHERE BINARY current_recipe.slug = BINARY history.old_slug)
GROUP BY history.old_slug
HAVING COUNT(DISTINCT history.recipe_id) = 1;

-- 033 | Sum each known nutrient independently. SUM stays NULL without any usable item.
CREATE OR REPLACE SQL SECURITY INVOKER VIEW recipe_nutrition_totals AS
SELECT r.id AS recipe_id, IF(r.nutrition_batch=0 AND r.servings>0,r.servings,NULL) AS portions,
 r.kcal_override IS NOT NULL AS is_manual,
 COUNT(n.recipe_id)-COUNT(n.grams*n.kcal_per_100g) AS missing,
 SUM(n.estimated) AS estimated, SUM(n.unspecified) AS unspecified,
 MAX(n.grams IS NULL OR n.kcal_per_100g IS NULL OR n.protein_per_100g IS NULL
     OR n.fat_per_100g IS NULL OR n.carbs_per_100g IS NULL OR n.fiber_per_100g IS NULL) AS is_partial,
 COALESCE(r.kcal_override,SUM(n.grams*n.kcal_per_100g)/100) AS kcal,
 SUM(n.grams*n.protein_per_100g)/100 AS protein,
 SUM(n.grams*n.fat_per_100g)/100 AS fat,
 SUM(n.grams*n.carbs_per_100g)/100 AS carbs,
 SUM(n.grams*n.fiber_per_100g)/100 AS fiber
FROM recipes r LEFT JOIN recipe_nutrition_items n ON n.recipe_id=r.id
GROUP BY r.id,r.nutrition_batch,r.servings,r.kcal_override;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW recipe_nutrition AS
SELECT t.*, ROUND(kcal) AS kcal_total, ROUND(kcal/portions) AS kcal_per_serving
FROM recipe_nutrition_totals t;
