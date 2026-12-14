<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;


final class RecipeGuideService
{
	public const Times = [15, 30, 60];


	public function __construct(private readonly Connection $database)
	{
	}


	public function questions(): array
	{
		return $this->database->fetchAll(
			'SELECT step_key AS `key`, title, skip_label AS `skip` FROM guide_questions ORDER BY position',
		);
	}


	public function categories(): array
	{
		return PhotoStorageService::expand('categories', $this->database->fetchAll(
			'SELECT c.id, c.name, c.icon, c.image_path, COUNT(*) AS matches
			 FROM categories c JOIN recipe_categories rc ON rc.category_id = c.id
			 JOIN recipes r ON r.id = rc.recipe_id
			 WHERE r.is_published = 1 AND (c.icon IS NOT NULL OR (c.section_code IN (\'main\', \'meal\') AND c.parent_id IS NULL))
			 GROUP BY c.id ORDER BY c.icon IS NULL, c.icon, c.sort_order, c.id',
		));
	}


	public function times(int $category): array
	{
		[$filter, $params] = $this->filter($category);
		$groups = $this->database->fetchAll(
			"SELECT r.preparation_minutes AS minutes, COUNT(*) AS total FROM recipes r
			 WHERE $filter AND r.preparation_minutes <= 60 GROUP BY r.preparation_minutes",
			...$params,
		);
		$options = [];
		foreach (self::Times as $time) {
			$count = 0;
			foreach ($groups as $group) {
				if ($group->minutes <= $time) {
					$count += $group->total;
				}
			}
			if ($count) {
				$options[] = ['id' => $time, 'name' => "Do $time minut", 'matches' => $count];
			}
		}
		return $options;
	}


	public function ingredients(int $category, int $minutes): array
	{
		[$filter, $params] = $this->filter($category, $minutes);
		return PhotoStorageService::expand('ingredients', $this->database->fetchAll(
			"SELECT i.id, i.name, i.image_path, COUNT(DISTINCT r.id) AS matches
			 FROM recipes r JOIN recipe_ingredients ri ON ri.recipe_id = r.id
			 JOIN ingredients i ON i.id = ri.ingredient_id AND i.is_approved = 1
			 WHERE $filter GROUP BY i.id ORDER BY matches DESC, i.name, i.id LIMIT 8",
			...$params,
		));
	}


	public function recommendations(int $category, int $minutes, int $food, int $seed, int $limit, int $offset): array
	{
		[$filter, $params] = $this->filter($category, $minutes);
		if ($food) {
			$filter .= ' AND EXISTS (SELECT 1 FROM recipe_ingredients ri WHERE ri.recipe_id = r.id AND ri.ingredient_id = ?)';
			$params[] = $food;
		}
		// Keep the shuffled order stable while paging through the same selection.
		return PhotoStorageService::expand('recipes', $this->database->fetchAll(
			"SELECT r.id, r.slug, r.title, r.description, r.preparation_minutes, r.difficulty, r.image_path, r.ingredients
			 FROM recipes r WHERE $filter ORDER BY CRC32(CONCAT(?, ':', r.id)), r.id LIMIT ? OFFSET ?",
			...array_merge($params, [$seed, $limit, $offset]),
		));
	}


	private function filter(int $category, int $minutes = 0): array
	{
		$filter = 'r.is_published = 1';
		$params = [];
		if ($category) {
			$filter .= ' AND EXISTS (SELECT 1 FROM recipe_categories rc WHERE rc.recipe_id = r.id AND rc.category_id = ?)';
			$params[] = $category;
		}
		if ($minutes) {
			$filter .= ' AND r.preparation_minutes <= ?';
			$params[] = $minutes;
		}
		return [$filter, $params];
	}
}
