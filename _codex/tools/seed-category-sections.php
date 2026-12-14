<?php declare(strict_types=1);

use App\Model\Recipe\PhotoStorageService;
use Nette\Database\Connection;
use Nette\Utils\FileSystem;

if (PHP_SAPI !== 'cli') {
	exit(1);
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$sections = json_decode(file_get_contents(__DIR__ . '/category-sections.json'), true, flags: JSON_THROW_ON_ERROR);
$photos = __DIR__ . '/category-photos/';
$www = dirname(__DIR__, 2) . '/www/';
foreach ($sections as $section) {
	foreach ($section['items'] as $item) {
		$file = $photos . $item['slug'] . '.webp';
		if (!is_file($file) || (getimagesize($file)[2] ?? null) !== IMAGETYPE_WEBP) {
			throw new RuntimeException("Chybí obrázek $file");
		}
	}
}

$db = (new App\Bootstrap)->bootWebApplication()->getByType(Connection::class);
if (!$db->fetch("SHOW COLUMNS FROM categories LIKE 'section_code'")) {
	foreach (explode(';', file_get_contents(__DIR__ . '/sql/018-category-sections.sql')) as $sql) {
		if (trim($sql) !== '') {
			$db->query(trim($sql));
		}
	}
}

// Enrich only the original demo recipes, without changing user-created recipes.
$links = [
	'pappardelle-s-pecenymi-rajcaty' => 'testovinova-jidla zelenina peceni obed bezmase',
	'nadychane-livance-s-ovocem' => 'ovoce svacina bezmase vegetarianske',
	'dynovy-krem-se-zazvorem' => 'kremove-polevky zeleninove-polevky zelenina vareni obed',
	'kureci-salat-s-avokadem' => 'zeleninove-salaty kureci-maso zelenina obed',
	'linecke-cukrovi' => 'peceni vanoce ceska-kuchyne',
	'nepecene-kokosove-kulicky' => 'vanoce oslavy',
	'vanilkove-rohlicky' => 'peceni vanoce ceska-kuchyne',
	'smazeny-kapr-se-salatem' => 'ryby-a-morske-plody smazeni ceska-kuchyne vanoce vecere',
	'panenka-s-rozmarynovymi-bramborami' => 'veprove-maso brambory peceni obed',
	'hovezi-gulas-s-knedlikem' => 'gulase hovezi-maso duseni ceska-kuchyne obed',
];

$db->transaction(function () use ($db, $sections, $photos, $www, $links): void {
	$ids = [];
	$order = 0;
	foreach ($sections as $code => $section) {
		$order++;
		if (!$db->fetchField('SELECT code FROM category_sections WHERE code = ?', $code)) {
			$db->query('INSERT INTO category_sections', [
				'code' => $code,
				'name' => $section['name'],
				'assignment_rule' => $section['rule'],
				'sort_order' => $order,
			]);
		}
		foreach ($section['items'] as $i => $item) {
			$slug = $item['slug'];
			$row = $db->fetch('SELECT * FROM categories WHERE slug = ? FOR UPDATE', $slug);
			$values = [
				'section_code' => $code,
				'sort_order' => $i + 1,
				'parent_id' => $item['parent'] ? $ids[$item['parent']] : null,
				'name' => $item['name'],
				'description' => $row->description ?? $item['description'],
				'meta_description' => $row->meta_description ?? $item['meta_description'],
			];
			if (!$row) {
				$db->query('INSERT INTO categories', $values + ['slug' => $slug]);
				$id = (int) $db->getInsertId();
			} else {
				$id = (int) $row->id;
				if ($row->section_code === null) {
					$db->query('UPDATE categories SET ? WHERE id = ?', $values, $id);
				}
			}
			$ids[$slug] = $id;
			if (empty($row->image_path) || $row->image_path === 'assets/frontend/8.webp') {
				$file = $photos . $slug . '.webp';
				$path = PhotoStorageService::directory('categories', $id) . '/' . $slug . '-' . substr(hash_file('sha256', $file), 0, 12) . '.webp';
				if (!is_file($www . $path)) {
					FileSystem::copy($file, $www . $path, false);
				}
				if (!hash_equals(hash_file('sha256', $file), hash_file('sha256', $www . $path))) {
					throw new RuntimeException("Chyba při kopírování $path");
				}
				$db->query('UPDATE categories SET image_path = ? WHERE id = ?', PhotoStorageService::filename('categories', $id, $path), $id);
			}
		}
	}
	foreach ($links as $recipe => $slugs) {
		foreach (explode(' ', $slugs) as $slug) {
			$db->query('INSERT INTO recipe_categories (recipe_id, category_id)
				SELECT id, ? FROM recipes r WHERE slug = ?
				AND NOT EXISTS (SELECT 1 FROM recipe_categories rc WHERE rc.recipe_id = r.id AND rc.category_id = ?)',
				$ids[$slug], $recipe, $ids[$slug]);
		}
	}
	foreach ($db->query('SELECT id, name FROM categories WHERE section_code IS NULL') as $row) {
		echo "Zařaďte ručně: $row->name\n";
	}
	echo count($ids), " kategorií v ", count($sections), " sekcích.\n";
});
