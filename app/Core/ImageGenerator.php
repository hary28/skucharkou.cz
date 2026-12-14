<?php declare(strict_types=1);

namespace App\Core;

use Nette\Utils\FileSystem;
use Nette\Utils\Image;
use Nette\Utils\ImageType;


final class ImageGenerator
{
	private const WebDirectory = __DIR__ . '/../../www/';
	private const Placeholder = 'assets/photo-placeholder.svg';
	private const MaxPixels = 16_000_000;
	private const MaxSide = 8192;


	public static function getUrlThumb(?string $path, bool $crop = false, int $width = 200, int $height = 200): ?string
	{
		// No photo was assigned. Keep text-only suggestions without an icon.
		if (!$path) {
			return null;
		}
		if (!preg_match('~^data/(?:recipes|ingredients|categories|articles|article-inline)/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.(?:webp|jpe?g|png)$~iD', $path)
			|| min($width, $height) < 1 || max($width, $height) > 2048
		) {
			return self::Placeholder;
		}

		$source = self::WebDirectory . $path;
		$mode = $crop ? 'c' : 'o';
		$thumb = self::prefix($path) . "{$width}x{$height}-$mode.webp";
		$target = self::WebDirectory . $thumb;
		try {
			$bytes = @filesize($source);
			if (!$bytes || $bytes > 32 * 1024 * 1024) {
				return self::Placeholder;
			}
			$type = Image::detectTypeFromFile($source, $w, $h);
			if (!in_array($type, [ImageType::WEBP, ImageType::JPEG, ImageType::PNG], true)
				|| min($w, $h) < 1 || max($w, $h) > self::MaxSide || $w * $h > self::MaxPixels
			) {
				return self::Placeholder;
			}

			$modified = @filemtime($target);
			if ($modified && $modified >= filemtime($source) && Image::detectTypeFromFile($target) === ImageType::WEBP) {
				// Filesystem access times are unreliable. Record use at most once per day.
				if ($modified < time() - 86400) {
					@touch($target);
				}
				return $thumb;
			}

			if (!self::hasMemory($w, $h, $width, $height, $bytes)) {
				return self::Placeholder;
			}

			$image = Image::fromFile($source, $type, $warnings);
			if ($warnings) {
				return self::Placeholder;
			}
			// Crop before scaling so panoramic images never need a huge intermediate bitmap.
			if ($crop) {
				$scale = min($w / $width, $h / $height);
				$image->crop('50%', '50%', max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
			}
			$image->resize($width, $height, $crop ? Image::Stretch : Image::ShrinkOnly);
			$content = $image->toString(ImageType::WEBP, 80);
			if (Image::detectTypeFromString($content) !== ImageType::WEBP) {
				return self::Placeholder;
			}
			FileSystem::createDir(dirname($target));
			FileSystem::writeAtomic($target, $content);
			return $thumb;
		} catch (\Nette\Utils\ImageException) {
			return self::Placeholder;
		} catch (\Throwable $error) {
			error_log(__METHOD__ . ": " . $error->getMessage());
			return self::Placeholder;
		}
	}


	private static function hasMemory(int $w, int $h, int $width, int $height, int $bytes): bool
	{
		// Allow for decoded image, crop, encoder buffers and PHP overhead.
		$required = 12 * ($w * $h + $width * $height) + 2 * $bytes + 8 * 1024 * 1024;
		$limit = ini_parse_quantity(ini_get('memory_limit'));
		return $limit < 0 || memory_get_usage(true) + $required < $limit;
	}


	public static function isStoredPhoto(string $path): bool
	{
		return (bool) preg_match(
			'~^data/(?:recipes|ingredients|categories|articles|article-inline)/(?:[0-9]+/[1-9][0-9]*/)?'
			. '(?:[a-f0-9]{32}\.(?:jpg|webp)|[a-z0-9][a-z0-9-]{0,79}-[a-f0-9]{12}\.webp)$~D',
			$path,
		);
	}


	public static function removeThumbnails(string $path): void
	{
		if (!self::isStoredPhoto($path)) {
			return;
		}
		foreach (glob(self::WebDirectory . self::prefix($path) . '*.webp') ?: [] as $file) {
			FileSystem::delete($file);
		}
	}


	private static function prefix(string $path): string
	{
		return 'data/temp/' . substr($path, 5) . '-';
	}
}
