<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Utils\Strings;


final class RecipeIngredients
{
	/** Keep the original amount and unit formatting where possible. */
	public static function renamedLine(array $item, string $name): string
	{
		$old = $item['name'] ?? '';
		$line = $item['ingredient'] ?? '';
		if ($old !== '' && str_ends_with($line, $old)) {
			return substr($line, 0, -strlen($old)) . $name;
		}
		return implode(' ', array_filter([$item['quantity'] ?? null, $item['unit'] ?? null, $name],
			static fn($part) => $part !== null && $part !== ''));
	}


	public static function parse(string $json, array $items, array $units): array
	{
		$rows = json_decode($json, true);
		if (!is_array($rows) || !array_is_list($rows) || count($rows) > 200) {
			throw new \InvalidArgumentException('Zadejte nejvýše 200 položek surovin.');
		}

		$catalog = [];
		foreach ($items as $item) {
			$catalog[Strings::lower($item->name)] = $item;
		}
		$ingredients = [];
		foreach ($rows as $index => $row) {
			if (!isset($row['name'], $row['unit'], $row['quantity'])
				|| !is_string($row['name']) || !is_string($row['unit']) || !is_string($row['quantity'])) {
				throw new \InvalidArgumentException('Neplatný formát položky surovin.');
			}
			$name = trim($row['name']);
			$unit = trim($row['unit']);
			$quantity = str_replace(',', '.', trim($row['quantity']));
			if ($name === '' && $unit === '' && $quantity === '') {
				continue;
			}
			if ($unit !== '' && !array_key_exists($unit, $units)) {
				throw new \InvalidArgumentException(sprintf('Vyberte jednotku z nabídky u suroviny %d.', $index + 1));
			}
			if ($name === '' || Strings::length($name) > 200
				|| ($quantity !== '' && !preg_match('~^[0-9]{1,9}(?:\.[0-9]{1,3})?$~D', $quantity))) {
				throw new \InvalidArgumentException(sprintf('Zkontrolujte název, jednotku a množství u suroviny %d.', $index + 1));
			}
			$item = $catalog[Strings::lower($name)] ?? null;
			$ingredients[] = [
				'ingredient_id' => $item?->id,
				'name' => $item?->name ?? $name,
				'unit' => $unit === '' ? null : $unit,
				'quantity' => $quantity === '' ? null : $quantity,
				'ingredient' => implode(' ', array_filter([$quantity, $unit, $name], fn(string $part): bool => $part !== '')),
			];
		}
		if (strlen(implode("\n", array_column($ingredients, 'ingredient'))) > 60000) {
			throw new \InvalidArgumentException('Seznam surovin je příliš dlouhý.');
		}
		return $ingredients;
	}
}
