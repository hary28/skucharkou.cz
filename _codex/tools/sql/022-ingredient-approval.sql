ALTER TABLE ingredients
	ADD COLUMN is_approved TINYINT(1) NOT NULL DEFAULT 1,
	ADD INDEX ingredients_approval (is_approved, name(180), id);

ALTER TABLE ingredients ALTER COLUMN is_approved SET DEFAULT 0;
