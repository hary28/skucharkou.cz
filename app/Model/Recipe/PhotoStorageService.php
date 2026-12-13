<?php declare(strict_types=1);

namespace App\Model\Recipe;

use App\Core\ImageGenerator;
use Nette\Http\FileUpload;
use Nette\Utils\FileSystem;
use Nette\Utils\Image;
use Nette\Utils\Strings;
use Tracy\Debugger;


final class PhotoStorageService
{
	private const WebDirectory = __DIR__ . '/../../../www';


	public static function directory(string $collection, int $id): string
	{
		if ($id < 1 || !in_array($collection, ['recipes', 'ingredients', 'categories'], true)) {
			throw new \InvalidArgumentException('Invalid photo owner.');
		}
		return 'data/' . $collection . '/' . intdiv($id, 1000) . '/' . $id;
	}


	public static function newPath(string $collection, int $id, string $title): string
	{
		$directory = self::directory($collection, $id);
		if ($collection === 'recipes' || $collection === 'ingredients') {
			$slug = rtrim(substr(Strings::webalize($title), 0, 80), '-');
			$fallback = ($collection === 'ingredients' ? 'surovina-' : 'recept-') . $id;
			$filename = ($slug !== '' ? $slug : $fallback) . '-' . bin2hex(random_bytes(6));
		} else {
			$filename = bin2hex(random_bytes(16));
		}
		return $directory . '/' . $filename . '.webp';
	}


	public function store(FileUpload $upload, string $collection, int $id, string $title = ''): string
	{
		[$width, $height] = $upload->getImageSize() ?? [0, 0];
		if (!$width || !$height || $width * $height > 16_000_000) {
			throw new \InvalidArgumentException('Invalid photo collection or dimensions.');
		}

		$path = self::newPath($collection, $id, $title);
		FileSystem::createDir(self::WebDirectory . '/' . dirname($path));
		try {
			$upload->toImage()->resize(1600, 1600, Image::ShrinkOnly)->save(self::WebDirectory . '/' . $path, 85);
		} catch (\Throwable $error) {
			$this->remove($path);
			throw $error;
		}
		return $path;
	}


	public function remove(?string $path): void
	{
		if ($path !== null && ImageGenerator::isStoredPhoto($path)) {
			try {
				FileSystem::delete(self::WebDirectory . '/' . $path);
				ImageGenerator::removeThumbnails($path);
			} catch (\Nette\IOException $error) {
				Debugger::log($error);
			}
		}
	}
}
