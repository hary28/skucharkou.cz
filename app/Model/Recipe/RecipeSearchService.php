<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;
use Nette\Utils\Strings;


final class RecipeSearchService
{
	private const IngredientName = 'COALESCE(catalog.name, item.name, item.ingredient) COLLATE utf8mb4_unicode_ci';


	public function __construct(private readonly Connection $database)
	{
	}


	public function ingredients(string $query): array
	{
		$terms = $this->terms($query);
		if (!$terms) {
			return [];
		}
		$parameters = [];
		foreach ($terms as $term) {
			array_push($parameters, $term, $term);
		}
		$catalogFilter = implode(' AND ', array_fill(0, count($terms),
			'(LOCATE(?, c.name COLLATE utf8mb4_unicode_ci) > 0 OR LOCATE(?, a.name COLLATE utf8mb4_unicode_ci) > 0)',
		));
		$itemName = 'COALESCE(item.name, item.ingredient) COLLATE utf8mb4_unicode_ci';
		$itemFilter = implode(' AND ', array_fill(0, count($terms), "LOCATE(?, $itemName) > 0"));
		return PhotoStorageService::ingredientSuggestions($this->database->fetchAll(
			"SELECT name AS title, MAX(image_path) AS photo FROM (
				SELECT c.name COLLATE utf8mb4_unicode_ci AS name, CONCAT(c.id, ':', NULLIF(c.image_path, '')) AS image_path FROM ingredients c
				LEFT JOIN ingredient_aliases a ON a.ingredient_id = c.id
				WHERE c.is_approved = 1 AND $catalogFilter
				UNION ALL
				SELECT $itemName, NULL
				FROM recipe_ingredients AS item JOIN recipes AS recipe ON recipe.id = item.recipe_id
				WHERE item.ingredient_id IS NULL AND recipe.is_published = 1 AND $itemFilter
					AND NOT EXISTS (SELECT 1 FROM ingredients pending WHERE pending.is_approved = 0
						AND pending.name COLLATE utf8mb4_unicode_ci = $itemName)
			) AS names GROUP BY name
			ORDER BY LOCATE(?, name) = 1 DESC, name LIMIT 4",
			...array_merge($parameters, $terms, [$query]),
		));
	}


	public function count(string $query, string $ingredient): int
	{
		[$filter, $parameters] = $this->filter($query, $ingredient);
		return (int) $this->database->fetchField("SELECT COUNT(*) FROM recipes AS recipe WHERE $filter", ...$parameters);
	}


	public function find(string $query, string $ingredient, int $limit, int $offset = 0): array
	{
		[$filter, $parameters] = $this->filter($query, $ingredient);
		$order = 'recipe.id';
		if ($query !== '') {
			$order = 'LOCATE(?, recipe.title COLLATE utf8mb4_unicode_ci) = 1 DESC,
				LOCATE(?, recipe.title COLLATE utf8mb4_unicode_ci) > 0 DESC, recipe.title, recipe.id';
			array_push($parameters, $query, $query);
		}
		return PhotoStorageService::expand('recipes', $this->database->fetchAll(
			"SELECT recipe.id, recipe.slug, recipe.title, recipe.preparation_minutes, recipe.difficulty, recipe.image_path
			 FROM recipes AS recipe WHERE $filter ORDER BY $order LIMIT ? OFFSET ?",
			...array_merge($parameters, [$limit, $offset]),
		));
	}


	private function filter(string $query, string $ingredient): array
	{
		$where = ['recipe.is_published = 1'];
		$parameters = [];
		foreach ($this->terms($query) as $term) {
			$where[] = "(LOCATE(?, CONCAT_WS(' ', recipe.title, recipe.description, recipe.ingredients) COLLATE utf8mb4_unicode_ci) > 0
				OR " . $this->ingredientExists('LOCATE(?, %s) > 0') . ')';
			array_push($parameters, $term, $term, $term);
		}
		if ($ingredient !== '') {
			$where[] = '(' . $this->ingredientExists('%s = ?') . '
				OR (NOT EXISTS (SELECT 1 FROM recipe_ingredients AS item WHERE item.recipe_id = recipe.id)
					AND LOCATE(?, recipe.ingredients COLLATE utf8mb4_unicode_ci) > 0))';
			array_push($parameters, $ingredient, $ingredient, $ingredient);
		}

		return [implode(' AND ', $where), $parameters];
	}


	private function ingredientExists(string $condition): string
	{
		return 'EXISTS (SELECT 1 FROM recipe_ingredients AS item
			LEFT JOIN ingredients AS catalog ON catalog.id = item.ingredient_id
			LEFT JOIN ingredient_aliases alias_name ON alias_name.ingredient_id = item.ingredient_id
			WHERE item.recipe_id = recipe.id AND (' . sprintf($condition, self::IngredientName)
				. ' OR ' . sprintf($condition, 'alias_name.name COLLATE utf8mb4_unicode_ci') . '))';
	}


	private function terms(string $query): array
	{
		return array_slice(Strings::split($query, '~[\s,]+~u', skipEmpty: true), 0, 8);
	}
}
