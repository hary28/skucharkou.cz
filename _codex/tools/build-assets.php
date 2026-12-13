<?php declare(strict_types=1);

use App\Core\AssetBuildService;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

try {
	(new AssetBuildService)->rebuildIfNeeded();
} catch (Throwable $error) {
	fwrite(STDERR, $error->getMessage() . PHP_EOL);
	exit(1);
}
