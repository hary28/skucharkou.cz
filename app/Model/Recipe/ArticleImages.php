<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Http\FileUpload;


final class ArticleImages
{
	private const Source = '~\bsrc="(/(?:data/article-inline/\d+/\d+/[a-f0-9]{32}\.webp|inline-new/\d+))"~D';


	/** Replace large data URLs before applying the editor's HTML size limit. */
	public static function prepare(string $html, array &$pending): string
	{
		if (strlen($html) > 5_500_000) {
			throw new \InvalidArgumentException('Text s obrázky je příliš velký. Zmenšete fotografie.');
		}
		$html = preg_replace_callback('~\bsrc=(["\'])(data:image/(?:webp|jpeg|png);base64,[A-Za-z0-9+/=]++)\1~i', static function ($match) use (&$pending) {
			$pending[] = $match[2];
			return 'src="/inline-new/' . array_key_last($pending) . '"';
		}, $html);
		if (preg_last_error() !== PREG_NO_ERROR || strlen($html) > 240000 || count($pending) > 20) {
			throw new \InvalidArgumentException('Zkraťte text nebo snižte počet nových obrázků na 20.');
		}
		$clean = RecipeText::sanitize($html, articleImages: true);
		preg_match_all('~<img\b[^>]*>~i', $clean, $images);
		$used = [];
		foreach ($images[0] as $tag) {
			if (!preg_match(self::Source, $tag, $match)) {
				throw new \InvalidArgumentException('Obrázky v textu vložte ze souboru. Vzdálené odkazy nejsou podporovány.');
			}
			if (str_starts_with($match[1], '/inline-new/')) {
				$key = basename($match[1]);
				if (!isset($pending[$key]) || isset($used[$key])) {
					throw new \InvalidArgumentException('Neplatná vazba obrázku v textu.');
				}
				$used[$key] = true;
			}
		}
		return $clean;
	}


	public static function editorHtml(string $html): string
	{
		$pending = [];
		$clean = self::prepare($html, $pending);
		return preg_replace_callback('~src="/inline-new/(\d+)"~', static fn($match) => 'src="' . ($pending[$match[1]] ?? '') . '"', $clean);
	}


	public static function paths(string $html, int $id): array
	{
		preg_match_all(self::Source, $html, $matches);
		$prefix = PhotoStorageService::directory('article-inline', $id) . '/';
		return array_unique(array_filter(array_map(static fn($url) => substr($url, 1), $matches[1]),
			static fn($path) => str_starts_with($path, $prefix)));
	}


	public static function store(string $html, int $id, array $pending, array $existing, PhotoStorageService $photos, array &$created): string
	{
		return preg_replace_callback(self::Source, static function ($match) use ($id, $pending, $existing, $photos, &$created) {
			$path = substr($match[1], 1);
			if (in_array($path, $existing, true)) {
				return $match[0];
			}
			if (!str_starts_with($path, 'inline-new/') || !isset($pending[basename($path)])) {
				throw new \InvalidArgumentException('Obrázek nepatří k tomuto článku. Nahrajte jej znovu.');
			}
			$bytes = base64_decode(explode(',', $pending[basename($path)], 2)[1], true);
			$file = tempnam(dirname(__DIR__, 3) . '/temp', 'article-');
			if (!$file) {
				throw new \RuntimeException('Dočasný soubor není dostupný.');
			}
			try {
				if (!$bytes || file_put_contents($file, $bytes) !== strlen($bytes)) {
					throw new \InvalidArgumentException('Neplatná data obrázku.');
				}
				$upload = new FileUpload($file);
				if (!in_array($upload->getContentType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
					throw new \InvalidArgumentException('Použijte JPG, PNG nebo WebP.');
				}
				$created[] = $photos->store($upload, 'article-inline', $id);
				return 'src="/' . end($created) . '"';
			} catch (\InvalidArgumentException | \Nette\Utils\ImageException $error) {
				throw new \InvalidArgumentException('Použijte platný obrázek do 16 megapixelů.', previous: $error);
			} finally {
				unlink($file);
			}
		}, $html);
	}
}
