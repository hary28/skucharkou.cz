<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;


final class RecipeText
{
	public static function sanitize(string $html, bool $articleImages = false): string
	{
		static $sanitizers = [];
		if (!isset($sanitizers[$articleImages])) {
			$config = (new HtmlSanitizerConfig)
				->withMaxInputLength(240_000)
				->allowElement('p')->allowElement('div')->allowElement('br')
				->allowElement('b')->allowElement('strong')->allowElement('i')->allowElement('em')
				->allowElement('u')->allowElement('s')->allowElement('h2')->allowElement('h3')
				->allowElement('ul')->allowElement('ol')->allowElement('li')
				->dropElement('script')->dropElement('style')->dropElement('iframe');
			if ($articleImages) {
				$config = $config->allowElement('img', ['src', 'alt'])->allowRelativeMedias()->allowMediaSchemes([]);
			}
			$sanitizers[$articleImages] = new HtmlSanitizer($config);
		}
		return $sanitizers[$articleImages]->sanitize($html);
	}


	public static function fromPlain(string $text): string
	{
		return nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
	}


	public static function toPlain(string $html): string
	{
		$html = preg_replace('~<br\s*/?>\s*|</(?:p|div|li|h2|h3)>\s*~i', "\n", $html);
		$text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		return trim(str_replace("\u{00A0}", ' ', $text));
	}
}
