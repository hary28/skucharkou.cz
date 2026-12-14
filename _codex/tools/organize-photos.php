<?php declare(strict_types=1);

use App\Core\ImageGenerator;
use App\Model\Recipe\PhotoStorageService;
use Nette\Database\Connection;
use Nette\Utils\FileSystem;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
	exit(1);
}

// Run after convert-photos.php, with uploads paused during the migration.
$db = (new App\Bootstrap)->bootWebApplication()->getByType(Connection::class);
$root = dirname(__DIR__, 2) . '/www/';
$backup = dirname(__DIR__) . '/photo-backup/';
$changes = [];
$archive = [];

foreach (['recipes' => 'id', 'recipe_photos' => 'recipe_id', 'ingredients' => 'id'] as $table => $owner) {
	$collection = $table === 'ingredients' ? 'ingredients' : 'recipes';
	$rows = $db->fetchAll("SELECT id, $owner AS owner_id, image_path FROM $table WHERE image_path <> ''");
	foreach ($rows as $row) {
		$source = PhotoStorageService::path($collection, (int) $row->owner_id, $row->image_path);
		$directory = PhotoStorageService::directory($collection, (int) $row->owner_id);
		if (dirname($source) === $directory) {
			continue;
		}
		if (preg_match("~^data/$collection/[a-f0-9]{32}\\.webp$~D", $source)) {
			$filename = basename($source);
			$archive[$source] = true;
		} elseif (preg_match('~^assets/frontend/[0-9]+\.webp$~D', $source)) {
			$filename = substr(hash('sha256', $source), 0, 32) . '.webp';
		} else {
			throw new RuntimeException("Unexpected photo path: $source");
		}

		$target = $directory . '/' . $filename;
		if (!is_file($root . $source) || (@getimagesize($root . $source)[2] ?? null) !== IMAGETYPE_WEBP) {
			throw new RuntimeException("Missing or invalid WebP: $source");
		}
		if (!is_file($root . $target)) {
			FileSystem::copy($root . $source, $root . $target, false);
		}
		if (!hash_equals(hash_file('sha256', $root . $source), hash_file('sha256', $root . $target))) {
			throw new RuntimeException("Copy mismatch: $target");
		}
		$changes[] = [$table, $row->id, $row->image_path, PhotoStorageService::filename($collection, (int) $row->owner_id, $target)];
	}
}

$db->transaction(function () use ($db, $changes): void {
	foreach ($changes as [$table, $id, $source, $target]) {
		$result = $db->query("UPDATE $table SET image_path = ? WHERE id = ? AND image_path = ?", $target, $id, $source);
		if ($result->getRowCount() !== 1) {
			throw new RuntimeException("Record changed: $table #$id");
		}
	}
});

foreach (array_keys($archive) as $source) {
	FileSystem::rename($root . $source, $backup . $source, false);
	ImageGenerator::removeThumbnails($source);
}
echo count($changes) . " updated references, " . count($archive) . " archived originals.\n";
