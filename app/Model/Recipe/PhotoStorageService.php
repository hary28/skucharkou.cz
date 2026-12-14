<?php declare(strict_types=1);

namespace App\Model\Recipe;

use App\Core\ImageGenerator;
use Nette\Database\Row;
use Nette\Http\FileUpload;
use Nette\Utils\FileSystem;
use Nette\Utils\Image;
use Nette\Utils\Strings;
use Tracy\Debugger;


final class PhotoStorageService
{
	private const MaxFilenameLength = 255;
	private const MaxSlugLength = 80;
	private const WebDirectory = __DIR__ . '/../../../www';


	public static function directory(string $collection, int $id): string
	{
		if ($id < 1 || !in_array($collection, ['recipes', 'ingredients', 'categories', 'articles', 'article-inline'], true)) {
			throw new \InvalidArgumentException('Invalid photo owner.');
		}
		return 'data/' . $collection . '/' . intdiv($id, 1000) . '/' . $id;
	}


	/** Keep foreign and legacy paths intact when a photo belongs to another record. */
	public static function filename(string $collection, int $id, ?string $path): ?string
	{
		if ($path !== null && ImageGenerator::isStoredPhoto($path) && dirname($path) === self::directory($collection, $id)) {
			$path = basename($path);
		}
		if ($path === null || Strings::length($path) <= self::MaxFilenameLength) {
			return $path;
		}
		// Never silently change a reference to an existing file in a different directory.
		if (str_contains($path, '/')) {
			throw new \DomainException('Cesta ke sdílenému obrázku je příliš dlouhá.');
		}
		$extension = pathinfo($path, PATHINFO_EXTENSION);
		return self::fitName(pathinfo($path, PATHINFO_FILENAME), $extension === '' ? '' : '.' . $extension);
	}


	private static function fitName(string $stem, string $suffix, int $limit = self::MaxFilenameLength): string
	{
		$available = min($limit, self::MaxFilenameLength - Strings::length($suffix));
		if ($available < 1) {
			throw new \DomainException('Neplatná přípona obrázku.');
		}
		return rtrim(Strings::substring($stem, 0, $available), '-') . $suffix;
	}


	public static function path(string $collection, int $id, ?string $file): ?string
	{
		if (!$file || str_contains($file, '/')) {
			return $file;
		}
		$path = self::directory($collection, $id) . '/' . $file;
		return ImageGenerator::isStoredPhoto($path) ? $path : $file;
	}


	/**
	 * Restore public paths at the repository boundary, including gallery and revision owners.
	 * @template T of Row|array|null
	 * @param T $result
	 * @return T
	 */
	public static function expand(string $collection, Row|array|null $result, ?int $owner = null): Row|array|null
	{
		foreach (is_array($result) ? $result : [$result] as $row) {
			if (!$row) {
				continue;
			}
			$id = $owner ?? (int) ($collection === 'recipes' ? ($row->recipe_id ?? $row->id ?? 0) : $row->id);
			if (isset($row->image_path)) {
				$row->image_path = isset($row->fallback_recipe_id)
					? self::path('recipes', (int) $row->fallback_recipe_id, $row->image_path)
					: self::path($collection, $id, $row->image_path);
			}
			if (isset($row->share_path)) {
				$row->share_path = self::path('articles', $id, $row->share_path);
			}
			if (isset($row->cover)) {
				$row->cover = self::path('recipes', $id, $row->cover);
			}
			unset($row->fallback_recipe_id);
		}
		return $result;
	}


	/** MAX() must select the owner and filename together when grouping by name. */
	public static function ingredientSuggestions(array $rows): array
	{
		foreach ($rows as $row) {
			if ($row->photo) {
				[$id, $file] = explode(':', $row->photo, 2);
				$row->photo = self::path('ingredients', (int) $id, $file);
			}
		}
		return $rows;
	}


	public static function newPath(string $collection, int $id, string $title): string
	{
		$directory = self::directory($collection, $id);
		if ($collection === 'recipes' || $collection === 'ingredients') {
			$slug = Strings::webalize($title);
			$fallback = ($collection === 'ingredients' ? 'surovina-' : 'recept-') . $id;
			// Reserve the unique suffix and extension before writing the file to disk.
			$suffix = '-' . bin2hex(random_bytes(6)) . '.webp';
			$filename = self::fitName($slug !== '' ? $slug : $fallback, $suffix, self::MaxSlugLength);
		} else {
			$filename = self::fitName(bin2hex(random_bytes(16)), '.webp');
		}
		return $directory . '/' . $filename;
	}


	public function store(FileUpload $upload, string $collection, int $id, string $title = '', bool $social = false): string
	{
		[$width, $height] = $upload->getImageSize() ?? [0, 0];
		if (!$width || !$height || $width * $height > 16_000_000) {
			throw new \InvalidArgumentException('Invalid photo collection or dimensions.');
		}

		$path = self::newPath($collection, $id, $title);
		FileSystem::createDir(self::WebDirectory . '/' . dirname($path));
		try {
			$image = $upload->toImage();
			if ($social) {
				$scale = min($width / 1200, $height / 630);
				$image->crop('50%', '50%', max(1, (int) round(1200 * $scale)), max(1, (int) round(630 * $scale)));
				$image->resize(1200, 630, Image::Stretch);
			} else {
				$image->resize(1600, 1600, Image::ShrinkOnly);
			}
			$image->save(self::WebDirectory . '/' . $path, 85);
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
