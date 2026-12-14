<?php declare(strict_types=1);

use App\Model\Recipe\PhotoStorageService;
use Nette\Database\Connection;
use Nette\Utils\FileSystem;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
	exit(1);
}

$db = (new App\Bootstrap)->bootWebApplication()->getByType(Connection::class);
$root = dirname(__DIR__, 2) . '/www/';
$count = 0;

// Keep the original URLs available for cached pages.
foreach ($db->fetchAll("SELECT id, name, image_path FROM ingredients WHERE image_path <> ''") as $row) {
	$old = PhotoStorageService::path('ingredients', (int) $row->id, $row->image_path);
	if (!preg_match('~^data/ingredients/(?:[0-9]+/[1-9][0-9]*/)?[a-f0-9]{32}\.webp$~D', $old)) {
		continue;
	}
	if ((getimagesize($root . $old)[2] ?? null) !== IMAGETYPE_WEBP) {
		throw new RuntimeException("Invalid WebP file $old");
	}

	$new = PhotoStorageService::newPath('ingredients', (int) $row->id, $row->name);
	FileSystem::copy($root . $old, $root . $new, false);
	$hash = hash_file('sha256', $root . $old);
	if (!$hash || $hash !== hash_file('sha256', $root . $new)) {
		throw new RuntimeException("Copy failed for $old");
	}
	$result = $db->query(
		'UPDATE ingredients SET image_path = ? WHERE id = ? AND image_path = ? AND name = ?',
		PhotoStorageService::filename('ingredients', (int) $row->id, $new), $row->id, $row->image_path, $row->name,
	);
	if ($result->getRowCount() !== 1) {
		throw new RuntimeException("Ingredient $row->id changed during migration.");
	}
	$count++;
}
echo "Updated $count ingredient photos.\n";
