<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;
use Nette\Database\Row;


final class RecipeRepository
{
	private const LegacySlugs = [
		'2530-babiccin-domaci-pernik' => 'babiccin-domaci-pernik',
	];


	public function __construct(private readonly Connection $database)
	{
	}


	private function catalogFilter(?int $categoryId): string
	{
		return $categoryId !== null
			? 'EXISTS (SELECT 1 FROM recipe_categories c WHERE c.recipe_id = r.id AND c.category_id = ?)'
			: 'EXISTS (SELECT 1 FROM recipe_ingredients i WHERE i.recipe_id = r.id AND i.ingredient_id = ?)';
	}


	public function latestCount(): int
	{
		return (int) $this->database->fetchField(
			'SELECT COUNT(*) FROM (SELECT id FROM recipes WHERE is_published = 1 ORDER BY id DESC LIMIT 100) latest',
		);
	}


	public function latestPage(int $limit, int $offset): array
	{
		return PhotoStorageService::expand('recipes', $this->database->fetchAll(
			'SELECT id, title, slug, image_path, preparation_minutes, difficulty FROM recipes
			 WHERE is_published = 1 ORDER BY id DESC LIMIT ? OFFSET ?',
			$limit, $offset,
		));
	}


	public function catalogCount(?int $categoryId, ?int $ingredientId): int
	{
		return (int) $this->database->fetchField(
			'SELECT COUNT(*) FROM recipes r WHERE r.is_published = 1 AND ' . $this->catalogFilter($categoryId),
			$categoryId ?? $ingredientId,
		);
	}


	public function catalogPage(?int $categoryId, ?int $ingredientId, int $limit, int $offset): array
	{
		return PhotoStorageService::expand('recipes', $this->database->fetchAll(
			'SELECT r.id, r.title, r.slug, r.image_path, r.preparation_minutes, r.difficulty FROM recipes r
			 WHERE r.is_published = 1 AND ' . $this->catalogFilter($categoryId) . ' ORDER BY r.id DESC LIMIT ? OFFSET ?',
			$categoryId ?? $ingredientId, $limit, $offset,
		));
	}


	private const ReviewJoins = "
		LEFT JOIN (
			SELECT recipe_id, MAX(id) AS revision_id FROM recipe_revisions
			WHERE status = 'review' GROUP BY recipe_id
		) rev ON rev.recipe_id = recipes.id
		LEFT JOIN (
			SELECT DISTINCT recipe_id FROM recipe_imports WHERE status = 'review'
		) imp ON imp.recipe_id = recipes.id";


	public function reviewCounts(string $query = ''): array
	{
		$row = $this->database->fetch(
			'SELECT COUNT(*) AS total, COUNT(CASE WHEN is_published = 0 THEN 1 END) AS drafts,
				COUNT(rev.revision_id) AS revisions,
				COUNT(imp.recipe_id) AS imports, COUNT(COALESCE(rev.revision_id, imp.recipe_id)) AS pending
			 FROM recipes' . self::ReviewJoins . ' WHERE LOCATE(?, recipes.title) > 0', $query,
		);
		return (array) $row;
	}


	/** @return list<Row> */
	public function page(int $limit, int $offset, string $filter = 'total', string $query = '', string $sort = 'newest'): array
	{
		$where = match ($filter) {
			'total' => '',
			'drafts' => ' AND is_published = 0',
			'pending' => ' AND (rev.revision_id IS NOT NULL OR imp.recipe_id IS NOT NULL)',
			'revisions' => ' AND rev.revision_id IS NOT NULL',
			'imports' => ' AND imp.recipe_id IS NOT NULL',
		};
		$order = match ($sort) {
			'newest' => 'id DESC',
			'views' => 'view_count DESC, id DESC',
			'views-asc' => 'view_count ASC, id DESC',
			'favorites' => 'favorite_count DESC, id DESC',
			'favorites-asc' => 'favorite_count ASC, id DESC',
		};
		return PhotoStorageService::expand('recipes', $this->database->fetchAll(
			'SELECT id, slug, title, preparation_minutes, difficulty, image_path, is_published, view_count,
				(SELECT COUNT(*) FROM recipe_favorites WHERE recipe_id = recipes.id) AS favorite_count,
				rev.revision_id, imp.recipe_id AS import_recipe_id
			 FROM recipes' . self::ReviewJoins . ' WHERE LOCATE(?, recipes.title) > 0' . $where . '
			 ORDER BY ' . $order . ' LIMIT ? OFFSET ?',
			$query,
			$limit,
			$offset,
		));
	}


	public function find(int $id): ?Row
	{
		return PhotoStorageService::expand('recipes', $this->database->fetch('SELECT * FROM recipes WHERE id = ?', $id));
	}


	/** @return list<Row> */
	public const HomeTags = [
		'budget' => 'Levné vaření',
		'pan' => 'Z jedné pánve',
		'kids' => 'Pro děti',
		'spring' => 'Jaro',
		'summer' => 'Léto',
		'autumn' => 'Podzim',
		'winter' => 'Zima',
		'christmas' => 'Vánoce',
	];


	public function homeSelections(): array
	{
		$month = (int) date('n');
		[$title, $tag, $categories] = match (true) {
			$month >= 11 => ['Voní to Vánocemi', 'christmas', ['vanoce', 'cukrovi']],
			$month >= 9 => ['Podzimní kuchyně', 'autumn', ['houby', 'zavareniny-a-nakladani']],
			$month >= 6 => ['Letní inspirace', 'summer', ['grilovaci-sezona', 'zmrzliny', 'limonady']],
			$month >= 3 => ['Jaro na talíři', 'spring', ['velikonoce', 'zeleninove-salaty']],
			default => ['Na zahřátí', 'winter', ['polevky', 'teple-napoje']],
		};
		$daily = 'CRC32(CONCAT(r.id, CURDATE()))';
		$select = 'SELECT r.id, r.slug, r.title, r.description, r.preparation_minutes, r.difficulty,
			r.image_path, r.ingredients FROM recipes r WHERE r.is_published = 1';
		$featured = PhotoStorageService::expand('recipes', $this->database->fetchAll("$select ORDER BY $daily, r.id LIMIT 4"));
		$season = PhotoStorageService::expand('recipes', $this->database->fetchAll(
			"$select AND (FIND_IN_SET(?, r.home_tags) OR EXISTS (
				SELECT 1 FROM recipe_categories rc JOIN categories c ON c.id = rc.category_id
				WHERE rc.recipe_id = r.id AND c.slug IN (?)
			)) ORDER BY $daily, r.id LIMIT 4",
			$tag, $categories,
		));
		$popular = PhotoStorageService::expand('recipes', $this->database->fetchAll(
			"$select ORDER BY (r.view_count + (SELECT COUNT(*) FROM recipe_favorites f WHERE f.recipe_id = r.id))
			 DESC, $daily, r.id LIMIT 4",
		));
		$latest = PhotoStorageService::expand('recipes', $this->database->fetchAll("$select ORDER BY r.id DESC LIMIT 4"));
		return compact('title', 'featured', 'season', 'popular', 'latest');
	}


	public const QuickTips = [
		'do-30-minut' => 'Do 30 minut',
		'bez-masa' => 'Bez masa',
		'levne-vareni' => 'Levné vaření',
	];

	public const DailyInspiration = [
		'do-15-minut' => 'Do 15 minut',
		'z-jedne-panve' => 'Z jedné pánve',
		'do-5-surovin' => 'Do 5 surovin',
		'pro-deti' => 'Pro děti',
	];


	private function inspirationFilter(string $slug): string
	{
		return match ($slug) {
			'do-15-minut' => 'r.preparation_minutes BETWEEN 1 AND 15',
			'do-30-minut' => 'r.preparation_minutes BETWEEN 1 AND 30',
			'do-5-surovin' => '(SELECT COUNT(*) FROM recipe_ingredients i WHERE i.recipe_id = r.id) BETWEEN 1 AND 5',
			'bez-masa' => "EXISTS (SELECT 1 FROM recipe_categories rc JOIN categories c ON c.id = rc.category_id
				WHERE rc.recipe_id = r.id AND c.slug IN ('bezmase', 'vegetarianske', 'veganske'))",
			'levne-vareni' => "FIND_IN_SET('budget', r.home_tags)",
			'z-jedne-panve' => "FIND_IN_SET('pan', r.home_tags)",
			'pro-deti' => "FIND_IN_SET('kids', r.home_tags)",
		};
	}


	public function inspirationCount(string $slug): int
	{
		$where = $this->inspirationFilter($slug);
		return (int) $this->database->fetchField("SELECT COUNT(*) FROM recipes r WHERE r.is_published = 1 AND $where");
	}


	public function inspirationPage(string $slug, int $limit, int $offset): array
	{
		$where = $this->inspirationFilter($slug);
		return PhotoStorageService::expand('recipes', $this->database->fetchAll(
			"SELECT r.id, r.slug, r.title, r.preparation_minutes, r.difficulty, r.image_path
			 FROM recipes r WHERE r.is_published = 1 AND $where ORDER BY r.id DESC LIMIT ? OFFSET ?",
			$limit, $offset,
		));
	}


	/** @param list<string> $slugs */
	public function publishedBySlugs(array $slugs): array
	{
		return $slugs ? PhotoStorageService::expand('recipes', $this->database->fetchAll(
			'SELECT id, slug, title, preparation_minutes, difficulty, image_path
			 FROM recipes WHERE is_published = 1 AND slug IN (?)',
			$slugs,
		)) : [];
	}


	public function randomPublishedSlug(): ?string
	{
		return $this->database->fetchField('SELECT slug FROM recipes WHERE is_published = 1 ORDER BY RAND() LIMIT 1');
	}


	public function findBySlug(string $slug, bool $includeDrafts = false): ?Row
	{
		return PhotoStorageService::expand('recipes', $this->database->fetch(
			'SELECT * FROM recipes WHERE slug = ?' . ($includeDrafts ? '' : ' AND is_published = 1'),
			$slug,
		));
	}


	public function redirectSlug(string $slug): ?string
	{
		$target = $this->database->fetchField(
			'SELECT r.slug FROM recipe_redirects d JOIN recipes r ON r.id = d.recipe_id
			 WHERE d.slug = ? AND r.is_published = 1 AND r.slug <> ?', $slug, $slug,
		);
		if ($target !== null || !isset(self::LegacySlugs[$slug])) {
			return $target;
		}

		// Recipes published before the redirect was registered have no history row.
		return $this->database->fetchField(
			'SELECT slug FROM recipes WHERE slug = ? AND is_published = 1
			 AND NOT EXISTS (SELECT 1 FROM recipe_redirects WHERE slug = ?)',
			self::LegacySlugs[$slug], $slug,
		);
	}


	public function checkRedirectOwner(string $slug, ?int $id): void
	{
		$owner = $this->database->fetchField('SELECT recipe_id FROM recipe_redirects WHERE slug = ? FOR UPDATE', $slug);
		if ($owner !== null && (int) $owner !== $id) {
			throw new \DomainException('Tato adresa už přesměrovává na jiný recept. Zvolte jinou adresu.');
		}
	}


	private function draftCategories(int $id): array
	{
		return array_column($this->database->fetchAll(
			'SELECT category_id FROM recipe_categories WHERE recipe_id = ? ORDER BY category_id', $id,
		), 'category_id');
	}


	public function draftVersion(Row $recipe): string
	{
		$id = (int) $recipe->id;
		return hash('sha256', json_encode([
			$recipe, $this->ingredients($id), $this->photos($id),
			$this->draftCategories($id),
		], JSON_THROW_ON_ERROR));
	}


	public function approveDraft(string $slug, string $version): void
	{
		$this->database->transaction(function () use ($slug, $version): void {
			$recipe = PhotoStorageService::expand('recipes', $this->database->fetch(
				'SELECT * FROM recipes WHERE slug = ? AND is_published = 0 FOR UPDATE', $slug,
			));
			if (!$recipe || !hash_equals($this->draftVersion($recipe), $version)) {
				throw new \DomainException('Recept se mezitím změnil. Zkontrolujte aktuální náhled.');
			}
			$id = (int) $recipe->id;
			if (trim($recipe->title) === '' || $recipe->preparation_minutes < 1 || $recipe->servings === 0) {
				throw new \DomainException('Zkontrolujte název, dobu přípravy a počet porcí v úpravě receptu.');
			}
			if (!$this->ingredients($id) || !RecipeProcedure::fromRecipe($recipe->instructions, $recipe->instructions_html)) {
				throw new \DomainException('Doplňte alespoň jednu surovinu a jeden krok postupu.');
			}
			$ids = $this->draftCategories($id);
			foreach (array_diff($this->completeCategories($ids, true), $ids) as $categoryId) {
				$this->database->query('INSERT INTO recipe_categories', ['recipe_id' => $id, 'category_id' => $categoryId]);
			}
			$this->database->query('UPDATE recipes SET is_published = 1 WHERE id = ?', $id);
			$this->registerLegacyRedirect($id, $slug);
			$this->syncImportStatus($id, true);
		});
	}


	private function registerLegacyRedirect(int $id, string $slug): void
	{
		$legacy = array_search($slug, self::LegacySlugs, true);
		if ($legacy === false) {
			return;
		}

		$this->database->query(
			'INSERT IGNORE INTO recipe_redirects (slug, recipe_id)
			 SELECT ?, ? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM recipes WHERE slug = ?)',
			$legacy, $id, $legacy,
		);
	}


	private function syncImportStatus(int $id, bool $published): void
	{
		$this->database->query(
			"UPDATE recipe_imports SET status = ? WHERE recipe_id = ? AND status IN ('review', 'done')",
			$published ? 'done' : 'review', $id,
		);
	}


	public function recordView(int $id): void
	{
		$this->database->query('UPDATE recipes SET view_count = view_count + 1 WHERE id = ? AND is_published = 1', $id);
	}


	public function recordFavorite(string $slug): void
	{
		// The legacy visitor_hash column now stores a random key per addition.
		$this->database->query(
			'INSERT INTO recipe_favorites (recipe_id, visitor_hash)
			 SELECT id, UNHEX(?) FROM recipes WHERE slug = ? AND is_published = 1',
			bin2hex(random_bytes(32)),
			$slug,
		);
	}


	/** @return list<Row> */
	public function photos(int $id): array
	{
		return PhotoStorageService::expand('recipes', $this->database->fetchAll('SELECT id, image_path, position FROM recipe_photos WHERE recipe_id = ? ORDER BY position, id', $id), $id);
	}


	public function nutrition(int $id): array
	{
		$row = $this->database->fetch('SELECT * FROM recipe_nutrition WHERE recipe_id = ?', $id);
		$result = (array) $row;
		$result['nutrients'] = [];
		foreach (['protein' => 'Bílkoviny', 'carbs' => 'Sacharidy', 'fat' => 'Tuky', 'fiber' => 'Vláknina'] as $key => $label) {
			if (isset($result[$key])) {
				$result['nutrients'][$key] = [
					'label' => $label,
					'grams' => round($result[$key] / ($result['portions'] ?: 1), 1),
				];
			}
		}
		return $result;
	}


	public function nutritionDetails(int $id): array
	{
		return $this->database->fetchAll(
			'SELECT * FROM recipe_nutrition_items WHERE recipe_id = ? AND (estimated OR grams IS NULL OR kcal_per_100g IS NULL)', $id,
		);
	}


	public function ingredients(int $id): array
	{
		return $this->database->fetchAll(
			'SELECT COALESCE(catalog.name, item.name, item.ingredient) AS name, COALESCE(units.code, item.unit) AS unit,
			    item.quantity, catalog.kcal_per_100g, units.grams_per_unit
			 FROM recipe_ingredients AS item LEFT JOIN ingredients AS catalog ON catalog.id = item.ingredient_id
			 LEFT JOIN units ON units.code = item.unit
			 WHERE item.recipe_id = ? ORDER BY item.position',
			$id,
		);
	}


	/** @return list<string>|null Removed photo paths, or null if the recipe no longer exists. */
	public function save(?int $id, array $recipe, ?array $ingredients, \Closure $storePhotos, ?array $photoPlan, ?array $categoryIds): ?array
	{
		return $this->database->transaction(function () use ($id, $recipe, $ingredients, $storePhotos, $photoPlan, $categoryIds): ?array {
			if ($ingredients !== null) {
				$ingredients = $this->resolveAliases($ingredients);
				$recipe['ingredients'] = implode("\n", array_column($ingredients, 'ingredient'));
			}
			$creating = $id === null;
			if ($creating) {
				$this->database->query('INSERT INTO recipes', $recipe + ['image_path' => '']);
				$id = (int) $this->database->getInsertId();
			} else {
				$current = $this->database->fetch('SELECT slug, is_published FROM recipes WHERE id = ? FOR UPDATE', $id);
				if (!$current) {
					return null;
				}
			}

			if (isset($recipe['slug']) && ($creating || $current->slug !== $recipe['slug'])) {
				$this->checkRedirectOwner($recipe['slug'], $id);
				// Reverting to a previous slug makes it canonical again.
				$this->database->query('DELETE FROM recipe_redirects WHERE slug = ? AND recipe_id = ?', $recipe['slug'], $id);
				if (!$creating && $current->is_published) {
					$this->database->query('INSERT INTO recipe_redirects', ['slug' => $current->slug, 'recipe_id' => $id]);
				}
			}

			if ($categoryIds !== null) {
				$categoryIds = $this->completeCategories($categoryIds, (bool) ($recipe['is_published'] ?? false));
				$this->database->query('DELETE FROM recipe_categories WHERE recipe_id = ?', $id);
				foreach ($categoryIds as $categoryId) {
					$this->database->query('INSERT INTO recipe_categories', ['recipe_id' => $id, 'category_id' => $categoryId]);
				}
			}
			if ($ingredients !== null) {
				$this->replaceIngredients($id, $ingredients);
			}
			[$coverPath, $removed] = $this->saveGallery($id, $storePhotos($id), $photoPlan);
			$this->database->query('UPDATE recipes SET ? WHERE id = ?', $recipe + ['image_path' => PhotoStorageService::filename('recipes', $id, $coverPath)], $id);
			if (!empty($recipe['is_published'])) {
				$this->registerLegacyRedirect($id, $recipe['slug'] ?? $current->slug);
			}
			if (!$creating && array_key_exists('is_published', $recipe)) {
				$this->syncImportStatus($id, (bool) $recipe['is_published']);
			}
			return $removed;
		});
	}


	public function delete(int $id): ?array
	{
		return $this->database->transaction(function () use ($id): ?array {
			if (!$this->lockRecipe($id)) {
				return null;
			}
			$paths = array_column($this->photos($id), 'image_path');
			$pending = PhotoStorageService::expand('recipes', $this->database->fetchAll('SELECT recipe_id, image_path FROM recipe_revisions WHERE recipe_id = ? AND image_path IS NOT NULL', $id));
			$paths = array_merge($paths, array_column($pending, 'image_path'));
			$this->database->query('DELETE FROM recipes WHERE id = ?', $id);
			return $paths;
		});
	}


	public function resolveAliases(array $items): array
	{
		foreach ($items as &$item) {
			if ($item['ingredient_id'] !== null) {
				continue;
			}
			$target = $this->database->fetch(
				'SELECT i.id, i.name FROM ingredient_aliases a JOIN ingredients i ON i.id = a.ingredient_id
				 WHERE a.name = ? LIMIT 1 LOCK IN SHARE MODE', $item['name'],
			);
			if ($target) {
				$item['ingredient'] = RecipeIngredients::renamedLine($item, $target->name);
				$item['ingredient_id'] = $target->id;
				$item['name'] = $target->name;
			}
		}
		return $items;
	}


	public function linkIngredients(array $items): array
	{
		$items = $this->resolveAliases($items);
		foreach ($items as &$item) {
			$this->database->query('INSERT INTO ingredients (name, is_approved) VALUES (?, 0) ON DUPLICATE KEY UPDATE id = id', $item['name']);
			$stored = $this->database->fetch('SELECT id, name FROM ingredients WHERE name = ?', $item['name']);
			$item['ingredient_id'] = $stored->id;
			$item['name'] = $stored->name;
		}
		return $items;
	}


	public function completeCategories(array $ids, bool $publishing): array
	{
		$ids = array_unique(array_map('intval', $ids));
		$roots = [];
		if ($ids) {
			$rows = $this->database->fetchAll('SELECT id, parent_id, section_code FROM categories WHERE id IN (?) LOCK IN SHARE MODE', $ids);
			if (count($rows) !== count($ids)) {
				throw new \DomainException('Vybraná kategorie už neexistuje.');
			}
			foreach ($rows as $row) {
				if ($row->parent_id !== null) {
					$ids[] = (int) $row->parent_id;
				}
				if ($row->section_code === 'main') {
					$roots[$row->parent_id ?? $row->id] = true;
				}
			}
		}
		if (count($roots) > 1 || ($publishing && !$roots)) {
			throw new \DomainException('Vyberte právě jednu hlavní kategorii. Podkategorie mohou být ze stejné větve.');
		}
		return array_values(array_unique($ids));
	}


	private function lockRecipe(int $id): bool
	{
		return $this->database->fetchField('SELECT id FROM recipes WHERE id = ? FOR UPDATE', $id) !== null;
	}


	private function replaceIngredients(int $id, array $ingredients): void
	{
		$selectedUnits = $this->countUnits(array_column($ingredients, 'unit'));
		if ($selectedUnits !== []) {
			$units = $this->database->fetchAll('SELECT code, is_active FROM units WHERE code IN (?) LOCK IN SHARE MODE', array_keys($selectedUnits));
			if (count($units) !== count($selectedUnits)) {
				throw new \DomainException('Některá z vybraných jednotek už není dostupná.');
			}
			$existing = $this->countUnits(array_column($this->ingredients($id), 'unit'));
			foreach ($units as $unit) {
				if (!$unit->is_active && $selectedUnits[$unit->code] > ($existing[$unit->code] ?? 0)) {
					throw new \DomainException('Neaktivní jednotku lze ponechat jen u stávajících položek receptu.');
				}
			}
		}

		$this->database->query('DELETE FROM recipe_ingredients WHERE recipe_id = ?', $id);
		$rows = [];
		foreach ($ingredients as $position => $ingredient) {
			$rows[] = [
				'recipe_id' => $id,
				'position' => $position + 1,
				'pantry_name' => PantryService::name($ingredient['name'] ?? $ingredient['ingredient']),
			] + $ingredient;
		}
		if ($rows) {
			$this->database->query('INSERT INTO recipe_ingredients', $rows);
		}
	}


	private function countUnits(array $codes): array
	{
		return array_count_values(array_filter($codes, static fn(?string $code): bool => $code !== null));
	}


	private function saveGallery(int $id, array $uploads, ?array $photoPlan): array
	{
		$existing = [];
		foreach ($this->photos($id) as $photo) {
			$existing['p' . $photo->id] = $photo;
		}
		$new = [];
		foreach ($uploads as $index => $path) {
			$new['u' . $index] = $path;
		}

		$available = array_keys($existing + $new);
		$order = $photoPlan['order'] ?? $available;
		$remove = $photoPlan['removed'] ?? [];
		$submitted = [...$order, ...$remove];
		sort($available);
		sort($submitted);
		if ($available !== $submitted || array_diff($remove, array_keys($existing))) {
			throw new \DomainException('Seznam fotografií se změnil. Zkontrolujte galerii a vyberte nové soubory znovu.');
		}

		$removed = [];
		foreach ($remove as $key) {
			$photo = $existing[$key];
			$this->database->query('DELETE FROM recipe_photos WHERE recipe_id = ? AND id = ?', $id, $photo->id);
			$removed[] = $photo->image_path;
		}

		$coverPath = '';
		foreach ($order as $index => $key) {
			$position = $index + 1;
			if (isset($existing[$key])) {
				$photo = $existing[$key];
				$path = $photo->image_path;
				if ((int) $photo->position !== $position) {
					$this->database->query('UPDATE recipe_photos SET position = ? WHERE id = ?', $position, $photo->id);
				}
			} else {
				$path = $new[$key];
				$this->database->query('INSERT INTO recipe_photos', ['recipe_id' => $id, 'position' => $position, 'image_path' => PhotoStorageService::filename('recipes', $id, $path)]);
			}
			if ($index === 0) {
				$coverPath = $path;
			}
		}

		return [$coverPath, $removed];
	}
}
