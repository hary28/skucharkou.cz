<?php declare(strict_types=1);

use App\Model\Recipe\PantryService;
use Nette\Database\Connection;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
	exit(1);
}

$db = (new App\Bootstrap)->bootWebApplication()->getByType(Connection::class);
if (!$db->fetch("SHOW COLUMNS FROM recipe_ingredients LIKE 'pantry_name'")) {
	$db->query("ALTER TABLE recipe_ingredients
		ADD pantry_name VARCHAR(200) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		ADD INDEX pantry_lookup (pantry_name, recipe_id)");
}

$last = 0;
while ($ids = $db->fetchAll('SELECT id FROM recipes WHERE id > ? ORDER BY id LIMIT 250', $last)) {
	$last = (int) end($ids)->id;
	$db->transaction(function () use ($db, $ids): void {
		$rows = $db->fetchAll(
			'SELECT ri.recipe_id, ri.position, ri.pantry_name, COALESCE(i.name, ri.name, ri.ingredient) AS name
			 FROM recipe_ingredients ri LEFT JOIN ingredients i ON i.id = ri.ingredient_id
			 WHERE ri.recipe_id IN (?) FOR UPDATE', array_column($ids, 'id'),
		);
		foreach ($rows as $row) {
			$name = PantryService::name($row->name);
			if ($row->pantry_name !== $name) {
				$db->query('UPDATE recipe_ingredients SET pantry_name = ? WHERE recipe_id = ? AND position = ?',
					$name, $row->recipe_id, $row->position);
			}
		}
	});
}
echo "Pantry index ready.\n";
