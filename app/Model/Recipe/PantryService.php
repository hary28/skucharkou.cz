<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;
use Nette\Utils\Strings;


final class PantryService
{
	private const Basics = ['sůl', 'pepř', 'voda'];

	// Preserve the original wording for the recipe and use the same name for matching.
	private const Names = [
		'cherry rajčat' => 'cherry rajčata',
		'česneku' => 'česnek',
		'olivového oleje' => 'olivový olej',
		'parmazánu' => 'parmazán',
		'hladké mouky' => 'hladká mouka',
		'mléka' => 'mléko',
		'prášku do pečiva' => 'prášek do pečiva',
		'vajíčko' => 'vejce',
		'vajíčka' => 'vejce',
		'vajec' => 'vejce',
		'zázvoru' => 'zázvor',
		'vývaru' => 'vývar',
		'smetany' => 'smetana',
		'hotových grilovaných kuřecích prsou' => 'grilovaná kuřecí prsa',
		'salátu' => 'salát',
		'citronu' => 'citron',
		'másla' => 'máslo',
		'moučkového cukru' => 'moučkový cukr',
		'piškotů' => 'piškoty',
		'kakaa' => 'kakao',
		'kokosu' => 'kokos',
		'mouky' => 'mouka',
		'vlašských ořechů' => 'vlašské ořechy',
		'cukru' => 'cukr',
		'filety kapra' => 'kapří filety',
		'hotového bramborového salátu' => 'bramborový salát',
		'vepřové panenky' => 'vepřová panenka',
		'brambor' => 'brambory',
		'hovězí kližky' => 'hovězí kližka',
	];


	public function __construct(private readonly Connection $database)
	{
	}


	public static function name(string $text): string
	{
		$text = Strings::lower(Strings::trim($text));
		$name = preg_replace(
			'~^(?:\d+(?:[.,/]\d+)?|půl|½|¼)\s*(?:(?:kg|g|ml|l|cm|ks|lžíce|lžic|lžička|lžičky|stroužky|stroužek|stroužků)\s+)?(?=\p{L})~u',
			'', $text,
		);
		return Strings::truncate(self::Names[$name] ?? $name, 200, '');
	}


	public static function ingredientFilters(array $values): array
	{
		return array_values(array_unique(array_filter(array_map(
			static fn(mixed $value): string => is_string($value) ? Strings::truncate(Strings::trim($value), 200, '') : '',
			array_slice($values, 0, 16),
		), static fn(string $name): bool => $name !== '')));
	}


	public function options(string $query, int $offset): array
	{
		return PhotoStorageService::ingredientSuggestions($this->database->fetchAll(
			"SELECT ri.pantry_name AS name, MAX(CONCAT(i.id, ':', NULLIF(i.image_path, ''))) AS photo, COUNT(DISTINCT r.id) AS matches
			 FROM recipe_ingredients ri JOIN recipes r ON r.id = ri.recipe_id
			 LEFT JOIN ingredients i ON i.id = ri.ingredient_id
			 WHERE r.is_published = 1 AND (ri.ingredient_id IS NULL OR i.is_approved = 1) AND ri.pantry_name <> '' AND LOCATE(?, ri.pantry_name) > 0
			 GROUP BY ri.pantry_name ORDER BY matches DESC, ri.pantry_name LIMIT 13 OFFSET ?",
			$query, $offset,
		));
	}


	public function find(array $include, array $exclude, int $limit, int $offset): array
	{
		$have = $include ?: [''];
		$skip = $exclude ?: [''];
		$available = [...$have, ...self::Basics];
		$candidates = $include
			? 'AND r.id IN (SELECT recipe_id FROM recipe_ingredients WHERE pantry_name IN (?))'
			: '';
		$params = [$have, $available];
		if ($include) {
			$params[] = $include;
		}
		// Rank the entire result set before pagination. Count repeated ingredients only once.
		$rows = PhotoStorageService::expand('recipes', $this->database->fetchAll(
			"SELECT r.id, r.slug, r.title, r.description, r.preparation_minutes, r.difficulty, r.image_path, r.ingredients,
				COUNT(DISTINCT CASE WHEN ri.pantry_name IN (?) THEN ri.pantry_name END) AS matched,
				COUNT(DISTINCT CASE WHEN ri.pantry_name NOT IN (?) THEN ri.pantry_name END) AS missing
			 FROM recipes r JOIN recipe_ingredients ri ON ri.recipe_id = r.id
			 WHERE r.is_published = 1 $candidates
			 GROUP BY r.id
			 HAVING MAX(ri.pantry_name IN (?)) = 0
			 ORDER BY missing, matched DESC, r.preparation_minutes, r.id LIMIT ? OFFSET ?",
			...array_merge($params, [$skip, $limit, $offset]),
		));
		$missing = [];
		if ($rows && $include) {
			$items = $this->database->fetchAll(
				'SELECT recipe_id, pantry_name FROM recipe_ingredients
				 WHERE recipe_id IN (?) AND pantry_name NOT IN (?) ORDER BY recipe_id, position',
				array_column($rows, 'id'), $available,
			);
			foreach ($items as $item) {
				$missing[$item->recipe_id][$item->pantry_name] = $item->pantry_name;
			}
		}
		return [$rows, $missing];
	}
}
