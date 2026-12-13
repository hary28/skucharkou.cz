<?php declare(strict_types=1);

use Nette\Database\Connection;
use Nette\Utils\Image;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli' || !function_exists('imagewebp') || !function_exists('imagecreatefromwebp')) {
	throw new RuntimeException('Run from CLI with GD WebP support.');
}

$db = (new App\Bootstrap)->bootWebApplication()->getByType(Connection::class);
$root = dirname(__DIR__, 2) . '/www/';
$tables = ['recipes', 'recipe_photos', 'ingredients'];
$changes = [];

foreach ($tables as $table) {
	$paths = $db->fetchAll("SELECT DISTINCT image_path FROM $table WHERE image_path <> '' AND image_path NOT LIKE '%.webp'");
	foreach ($paths as $row) {
		$source = $row->image_path;
		if (!preg_match('~^(?:assets/frontend/\d+|data/(?:ingredients|recipes)/(?:[0-9]+/[1-9][0-9]*/)?[a-f0-9]{32})\.(?:jpe?g|png)$~iD', $source)) {
			throw new RuntimeException("Unexpected path: $source");
		}
		$changes[$source][] = $table;
	}
}

// Keep originals for existing links. Publish the new paths only after verifying every file.
$targets = [];
foreach ($changes as $source => $references) {
	$target = pathinfo($source, PATHINFO_DIRNAME) . '/' . pathinfo($source, PATHINFO_FILENAME) . '.webp';
	$image = Image::fromFile($root . $source);
	if (!is_file($root . $target)) {
		$image->save($root . $target, 85);
	}
	$converted = Image::fromFile($root . $target, $type);
	if ($type !== IMAGETYPE_WEBP || $converted->getWidth() !== $image->getWidth() || $converted->getHeight() !== $image->getHeight()) {
		throw new RuntimeException("Invalid WebP: $target");
	}
	unset($image, $converted);
	$targets[$source] = $target;
}

$db->transaction(function () use ($db, $changes, $targets): void {
	foreach ($changes as $source => $references) {
		foreach ($references as $table) {
			$db->query("UPDATE $table SET image_path = ? WHERE image_path = ?", $targets[$source], $source);
		}
	}
});

echo count($changes) . " photos migrated.\n";
