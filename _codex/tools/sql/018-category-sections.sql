CREATE TABLE IF NOT EXISTS category_sections (
	code VARCHAR(24) NOT NULL PRIMARY KEY,
	name VARCHAR(100) NOT NULL UNIQUE,
	sort_order SMALLINT UNSIGNED NOT NULL,
	assignment_rule VARCHAR(500) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE categories
	ADD section_code VARCHAR(24) NULL,
	ADD parent_id INT UNSIGNED NULL,
	ADD sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
	ADD INDEX category_order (section_code, sort_order),
	ADD CONSTRAINT category_section FOREIGN KEY (section_code) REFERENCES category_sections(code),
	ADD CONSTRAINT category_parent FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE RESTRICT;
