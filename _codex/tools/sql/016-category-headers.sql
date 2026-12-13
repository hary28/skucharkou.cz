ALTER TABLE categories
	ADD description TEXT NULL,
	ADD meta_description VARCHAR(255) NULL,
	ADD image_path VARCHAR(255) NULL;

UPDATE categories SET
	description = 'Co dnes k obědu nebo k večeři? Když máte naspěch, zkuste těstoviny s pečenými rajčaty. Na neděli si nechte vepřovou panenku s rozmarýnovými bramborami nebo hovězí guláš s knedlíkem.',
	meta_description = 'Vyberte si hlavní jídlo k obědu nebo večeři. Najdete tu recepty na těstoviny, vepřovou panenku i hovězí guláš s dobou přípravy a postupem krok za krokem.',
	image_path = 'assets/frontend/8.webp'
WHERE slug = 'hlavni-jidla';
