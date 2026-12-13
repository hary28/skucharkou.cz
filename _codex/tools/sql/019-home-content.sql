ALTER TABLE recipes ADD COLUMN home_tags SET('budget','pan','kids','spring','summer','autumn','winter','christmas') NOT NULL DEFAULT '';

CREATE TABLE articles (
	id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
	title VARCHAR(200) NOT NULL,
	body MEDIUMTEXT NOT NULL,
	recipe_slug VARCHAR(160) NULL,
	is_published TINYINT(1) NOT NULL DEFAULT 0,
	INDEX (is_published, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO articles (title, body, recipe_slug, is_published) VALUES
('Jak dostat omáčku na každou nudli', 'Než slijete těstoviny, naberte hrnek vody z hrnce. Škrob z těstovin pomůže spojit vodu s tukem v omáčce.

Těstoviny přendejte přímo do pánve s omáčkou asi minutu před koncem vaření. Přidejte dvě lžíce odložené vody a vše důkladně promíchejte. Když omáčka stéká na dno, ještě chvíli míchejte na mírném ohni. Pokud se těstoviny lepí, přidejte další lžíci vody.

Pánev odstavte a teprve potom vmíchejte jemně nastrouhaný parmazán. Bazalku přidejte až na talíři, aby si uchovala vůni.', 'pappardelle-s-pecenymi-rajcaty', 1),
('Co dělat, když se linecké těsto trhá', 'Nejdřív se podívejte na okraje těsta. Jestli praskají hned při prvním tahu válečkem a těsto je tvrdé, nechte ho po vytažení z lednice pár minut povolit.

Když se naopak těsto leskne a lepí na váleček, přesuňte ho i s pečicím papírem na deset minut do lednice. Další mouka by mohla cukroví zbytečně vysušit.

Těsto rozdělte na dvě části. První vyválejte mezi dvěma archy papíru a druhou zatím nechte v chladu. Na jeden plech dávejte tvary podobné velikosti, aby se upekly rovnoměrně.', 'linecke-cukrovi', 1),
('Dýňová polévka s výraznější chutí', 'Pro hlubší chuť zkuste část dýně upéct. Kousky hokkaida promíchejte s trochou oleje, rozložte v jedné vrstvě a při 200 °C pečte asi 25 minut, dokud nezačnou zlátnout.

Zbytek dýně uvařte s cibulí a zázvorem. Před mixováním část vývaru odlijte stranou, přidejte pečenou dýni a rozmixujte. Odloženým vývarem pak dolaďte hustotu.

Je-li polévka příliš sladká, zkuste do jedné lžíce přidat kapku citronu. Když vám kombinace zachutná, dochuťte postupně celý hrnec.', 'dynovy-krem-se-zazvorem', 1);

UPDATE recipes SET home_tags = 'spring,summer' WHERE slug = 'pappardelle-s-pecenymi-rajcaty';
UPDATE recipes SET home_tags = 'budget,pan,kids,spring,summer' WHERE slug = 'nadychane-livance-s-ovocem';
UPDATE recipes SET home_tags = 'budget,autumn,winter' WHERE slug = 'dynovy-krem-se-zazvorem';
UPDATE recipes SET home_tags = 'spring,summer' WHERE slug = 'kureci-salat-s-avokadem';
UPDATE recipes SET home_tags = 'christmas' WHERE slug = 'linecke-cukrovi';
UPDATE recipes SET home_tags = 'christmas' WHERE slug = 'nepecene-kokosove-kulicky';
UPDATE recipes SET home_tags = 'christmas' WHERE slug = 'vanilkove-rohlicky';
UPDATE recipes SET home_tags = 'christmas' WHERE slug = 'smazeny-kapr-se-salatem';
UPDATE recipes SET home_tags = 'autumn' WHERE slug = 'panenka-s-rozmarynovymi-bramborami';
UPDATE recipes SET home_tags = 'winter,autumn' WHERE slug = 'hovezi-gulas-s-knedlikem';

ALTER TABLE category_sections ADD COLUMN tab_label VARCHAR(60) NULL;
UPDATE category_sections SET tab_label = CASE code
	WHEN 'main' THEN 'Hlavní kategorie'
	WHEN 'meal' THEN 'Denní jídlo'
	WHEN 'ingredient' THEN 'Suroviny'
	WHEN 'method' THEN 'Příprava'
	WHEN 'cuisine' THEN 'Kuchyně'
	WHEN 'diet' THEN 'Stravování'
	WHEN 'occasion' THEN 'Příležitosti'
END;

CREATE TABLE guide_questions (
	step_key VARCHAR(24) PRIMARY KEY,
	title VARCHAR(200) NOT NULL,
	skip_label VARCHAR(100) NOT NULL,
	position TINYINT UNSIGNED NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO guide_questions (step_key, title, skip_label, position) VALUES
('category', 'Co chcete připravit?', 'Cokoliv', 1),
('minutes', 'Kolik máte času?', 'Bez omezení', 2),
('food', 'Z čeho chcete vařit?', 'Nechte se překvapit', 3);

ALTER TABLE articles ADD COLUMN recipe_id INT UNSIGNED NULL,
	ADD FOREIGN KEY (recipe_id) REFERENCES recipes(id) ON DELETE SET NULL;
UPDATE articles a JOIN recipes r ON r.slug = a.recipe_slug SET a.recipe_id = r.id;
