<?php declare(strict_types=1);

namespace App\Core;



final class ThumbnailCleanup
{
	private const Root = __DIR__ . '/../../www/';
	private const Lifetime = 90 * 86400;
	private const Batch = 500;


	// Process a batch on catalog visits, then pause for a day after a full pass.
	public static function run(): void
	{
		$root = self::Root . 'data/temp';
		if (!is_dir($root) || is_link($root)) {
			return;
		}
		$state = @fopen(__DIR__ . '/../../temp/thumbnails.state', 'c+');
		if (!$state) {
			return;
		}
		try {
			if (!flock($state, LOCK_EX | LOCK_NB)) {
				return;
			}
			[$next, $offset] = array_pad(explode(':', stream_get_contents($state)), 2, 0);
			if ((int) $next > time()) {
				return;
			}
			$offset = self::sweep($root, (int) $offset);
			rewind($state);
			ftruncate($state, 0);
			fwrite($state, ($offset === null ? time() + 86400 : 0) . ':' . ($offset ?? 0));
		} catch (\Throwable $error) {
			error_log(__METHOD__ . ": " . $error->getMessage());
		} finally {
			fclose($state);
		}
	}


	private static function sweep(string $root, int $offset): ?int
	{
		$directory = new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS);
		$files = new \RecursiveIteratorIterator($directory, flags: \RecursiveIteratorIterator::CATCH_GET_CHILD);
		$remaining = self::Batch;
		$position = 0;
		foreach ($files as $file) {
			if ($position++ < $offset) {
				continue;
			}
			$path = $file->getPathname();
			$name = str_replace('\\', '/', substr($path, strlen($root) + 1));
			if (!$file->isLink() && $file->isFile() && self::expired($name, $file->getMTime()) && @unlink($path)) {
				$position--;
			}
			if (--$remaining === 0) {
				return $position;
			}
		}
		return null;
	}


	private static function expired(string $name, int $modified): bool
	{
		if (!preg_match('~^((?:data/)?(?:recipes|ingredients|categories))/((?:[\w-]+/)*[\w-]+)(\.(?:webp|jpe?g|png))?-\d+x\d+-[co]\.webp$~iD', $name, $parts)) {
			return false;
		}
		// Old cache entries lacked the source extension and sometimes repeated data/.
		if ($modified < time() - self::Lifetime || !isset($parts[3])) {
			return true;
		}
		return !is_file(self::Root . 'data/' . $parts[1] . '/' . $parts[2] . $parts[3]);
	}
}
