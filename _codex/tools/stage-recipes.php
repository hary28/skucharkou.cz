<?php declare(strict_types=1);

use Nette\Database\Connection;

if (PHP_SAPI !== 'cli') {
	exit(1);
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/audit-recipes.php';

if (!$candidates) {
	throw new RuntimeException('No import candidates found.');
}
$db = (new App\Bootstrap)->bootWebApplication()->getByType(Connection::class);
$db->query(file_get_contents(__DIR__ . '/sql/017-recipe-imports.sql'));
$hashes = array_column($candidates, 10, 1);
$db->transaction(function () use ($db, $source, $hashes, $published, $photos): void {
	$existing = $db->fetchPairs('SELECT legacy_id, 1 FROM recipe_imports');
	$batch = [];
	foreach (legacyRows($source) as $table => $row) {
		$id = $row[0];
		if ($table !== 'recepty' || !isset($hashes[$id]) || isset($existing[$id])) {
			continue;
		}
		$batch[] = [
			'legacy_id' => $id,
			'title' => $row[2],
			'slug' => $row[3],
			'category_ids' => $row[1],
			'ingredients' => $row[4],
			'procedure_text' => $row[5],
			'notes' => $row[6],
			'servings' => (int) $row[7],
			'preparation_time' => $row[8],
			'votes_up' => (int) $row[9],
			'votes_down' => (int) $row[10],
			'views' => (int) $row[11],
			'has_photo' => (int) isset($photos[$id]),
			'content_hash' => $hashes[$id],
			'status' => $published[$hashes[$id]] > 1 ? 'duplicate' : 'pending',
		];
		if (count($batch) === 100) {
			$db->query('INSERT INTO recipe_imports', $batch);
			$batch = [];
		}
	}
	if ($batch) {
		$db->query('INSERT INTO recipe_imports', $batch);
	}
});
foreach ($db->query('SELECT status, COUNT(*) AS total FROM recipe_imports GROUP BY status') as $row) {
	echo "$row->status: $row->total\n";
}
