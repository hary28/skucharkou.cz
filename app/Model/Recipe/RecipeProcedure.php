<?php declare(strict_types=1);

namespace App\Model\Recipe;

use DOMDocument;
use DOMElement;
use Nette\Utils\Strings;


final class RecipeProcedure
{
	/** @return list<array{title: string, steps: list<string>}> */
	public static function fromRecipe(string $stored, ?string $legacyHtml): array
	{
		$steps = json_decode($stored, true, flags: JSON_THROW_ON_ERROR);
		if (isset($steps[0]) && is_array($steps[0])) {
			return self::clean($stored);
		}
		if ($legacyHtml === null) {
			return $steps === [] ? [] : [['title' => '', 'steps' => array_map(RecipeText::fromPlain(...), $steps)]];
		}

		$document = new DOMDocument;
		$document->loadHTML('<!doctype html><meta charset="utf-8"><body>' . RecipeText::sanitize($legacyHtml), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		$body = $document->getElementsByTagName('body')->item(0);
		if ($body === null) {
			return [];
		}
		$sections = [];
		$title = '';
		$steps = [];
		$fragment = '';
		foreach ($body->childNodes as $node) {
			$tag = $node instanceof DOMElement ? $node->tagName : '';
			if (in_array($tag, ['h2', 'h3', 'ol', 'ul', 'p', 'div', 'br'], true)) {
				self::appendStep($steps, $fragment);
				$fragment = '';
			}
			if ($tag === 'h2' || $tag === 'h3') {
				if ($steps !== []) {
					$sections[] = ['title' => $title, 'steps' => $steps];
					$steps = [];
				}
				$title = trim($node->textContent);
			} elseif ($tag === 'ol' || $tag === 'ul') {
				foreach ($node->childNodes as $item) {
					if ($item instanceof DOMElement && $item->tagName === 'li') {
						$html = '';
						foreach ($item->childNodes as $child) {
							$html .= $document->saveHTML($child);
						}
						self::appendStep($steps, $html);
					}
				}
			} elseif ($tag === 'p' || $tag === 'div') {
				self::appendStep($steps, $document->saveHTML($node));
			} elseif ($tag !== 'br') {
				$fragment .= $document->saveHTML($node);
			}
		}
		self::appendStep($steps, $fragment);
		if ($steps !== []) {
			$sections[] = ['title' => $title, 'steps' => $steps];
		}
		return $sections;
	}


	/** @return list<array{title: string, steps: list<string>}> */
	public static function clean(string $json, bool $allowIncomplete = false): array
	{
		$submitted = strlen($json) <= 240000 ? json_decode($json, true) : null;
		if (!is_array($submitted) || !array_is_list($submitted) || count($submitted) > 40) {
			throw new \InvalidArgumentException('Postup může mít nejvýše 40 sekcí.');
		}

		$sections = [];
		$length = 0;
		$count = 0;
		foreach ($submitted as $section) {
			if (!isset($section['title'], $section['steps']) || !is_string($section['title'])
				|| !is_array($section['steps']) || !array_is_list($section['steps'])) {
				throw new \InvalidArgumentException('Sekce postupu má neplatný formát.');
			}
			$title = Strings::trim($section['title']);
			$count += count($section['steps']);
			if (Strings::length($title) > 120 || $count > 200) {
				throw new \InvalidArgumentException('Název sekce může mít nejvýše 120 znaků a postup nejvýše 200 kroků.');
			}

			$steps = [];
			foreach ($section['steps'] as $html) {
				if (!is_string($html)) {
					throw new \InvalidArgumentException('Krok postupu má neplatný formát.');
				}
				$safe = RecipeText::sanitize($html);
				$length += Strings::length(RecipeText::toPlain($safe));
				self::appendStep($steps, $safe);
			}
			if ($steps !== []) {
				$sections[] = ['title' => $title, 'steps' => $steps];
			} elseif ($title !== '') {
				if (!$allowIncomplete) {
					throw new \InvalidArgumentException('Do každé pojmenované sekce přidejte alespoň jeden krok.');
				}
				$sections[] = ['title' => $title, 'steps' => []];
			}
		}
		if ($length > 10000) {
			throw new \InvalidArgumentException('Postup může mít nejvýše 10 000 znaků.');
		}
		return $sections;
	}


	private static function appendStep(array &$steps, string $html): void
	{
		if (RecipeText::toPlain($html) !== '') {
			$steps[] = $html;
		}
	}
}
