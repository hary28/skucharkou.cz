CREATE TABLE categories (
	id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
	name VARCHAR(100) NOT NULL UNIQUE,
	slug VARCHAR(120) NOT NULL UNIQUE,
	icon TINYINT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE recipe_categories (
	recipe_id INT UNSIGNED NOT NULL,
	category_id INT UNSIGNED NOT NULL,
	PRIMARY KEY (recipe_id, category_id),
	KEY category_recipes (category_id, recipe_id),
	FOREIGN KEY (recipe_id) REFERENCES recipes(id) ON DELETE CASCADE,
	FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO categories (name, slug, icon) VALUES
	('Snídaně', 'snidane', 0),
	('Hlavní jídla', 'hlavni-jidla', 1),
	('Polévky', 'polevky', 2),
	('Saláty', 'salaty', 3),
	('Těstoviny', 'testoviny', 4),
	('Dezerty', 'dezerty', 5),
	('Cukroví', 'cukrovi', 6),
	('Večeře', 'vecere', 7);

INSERT INTO recipe_categories (recipe_id, category_id)
SELECT r.id, c.id FROM recipes r JOIN categories c ON
	(c.slug = 'snidane' AND r.slug IN ('avokadovy-toast-s-vejcem','nadychane-livance-s-ovocem'))
	OR (c.slug = 'hlavni-jidla' AND r.slug IN ('panenka-s-rozmarynovymi-bramborami','hovezi-gulas-s-knedlikem','spagety-s-masovym-ragu','smazeny-kapr-se-salatem','pappardelle-s-pecenymi-rajcaty','zapecene-brambory-se-syrem'))
	OR (c.slug = 'polevky' AND r.slug = 'dynovy-krem-se-zazvorem')
	OR (c.slug = 'salaty' AND r.slug = 'kureci-salat-s-avokadem')
	OR (c.slug = 'testoviny' AND r.slug IN ('pappardelle-s-pecenymi-rajcaty','spagety-s-masovym-ragu'))
	OR (c.slug = 'dezerty' AND r.slug IN ('nadychane-livance-s-ovocem','linecke-cukrovi','nepecene-kokosove-kulicky','vanilkove-rohlicky'))
	OR (c.slug = 'cukrovi' AND r.slug IN ('linecke-cukrovi','nepecene-kokosove-kulicky','vanilkove-rohlicky'))
	OR (c.slug = 'vecere' AND r.slug IN ('kureci-salat-s-avokadem','zapecene-brambory-se-syrem','avokadovy-toast-s-vejcem','pappardelle-s-pecenymi-rajcaty'));
