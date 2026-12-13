<?php declare(strict_types=1);

namespace App\Core;

use DOMDocument;
use RuntimeException;


final class SvgSprite
{
	private const NS = 'http://www.w3.org/2000/svg';


	public function __construct(private readonly string $rootDir)
	{
	}


	public function sources(): array
	{
		$files = glob($this->rootDir . '/www/assets/icons/*.svg');
		if (!$files) {
			throw new RuntimeException('No SVG icons found in www/assets/icons.');
		}
		return array_map(static fn(string $file) => 'www/assets/icons/' . basename($file), $files);
	}


	public function compile(array $files): string
	{
		$sprite = new DOMDocument;
		$root = $sprite->createElementNS(self::NS, 'svg');
		$sprite->appendChild($root);
		foreach ($files as $file) {
			$id = pathinfo($file, PATHINFO_FILENAME);
			$doc = new DOMDocument;
			if (!preg_match('~^[a-zA-Z0-9_-]+$~D', $id)
				|| !@$doc->load($this->rootDir . '/' . $file, LIBXML_NONET | LIBXML_NOBLANKS)
				|| $doc->doctype || $doc->documentElement->localName !== 'svg'
			) {
				throw new RuntimeException("Invalid SVG icon $file.");
			}

			$svg = $doc->documentElement;
			$symbol = $sprite->createElementNS(self::NS, 'symbol');
			$symbol->setAttribute('id', $id);
			foreach ($svg->attributes as $attribute) {
				if (!in_array($attribute->name, ['id', 'width', 'height', 'version'], true)) {
					$symbol->setAttribute($attribute->name, $attribute->value);
				}
			}
			if (!$symbol->hasAttribute('viewBox')) {
				$width = (float) $svg->getAttribute('width');
				$height = (float) $svg->getAttribute('height');
				if ($width <= 0 || $height <= 0) {
					throw new RuntimeException("Missing SVG dimensions in $file.");
				}
				$symbol->setAttribute('viewBox', "0 0 $width $height");
			}
			foreach ($svg->childNodes as $child) {
				$symbol->appendChild($sprite->importNode($child, true));
			}
			$root->appendChild($symbol);
		}
		return $sprite->saveXML($root) . "\n";
	}
}
