<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Application\BadRequestException;
use Nette\Database\Connection;
use Nette\Http\FileUpload;
use Nette\Utils\Strings;


final class RecipeImportService
{
	public function __construct(
		private readonly Connection $db,
		private readonly RecipeRepository $recipes,
		private readonly RecipeRevisionRepository $revisions,
		private readonly CategoryRepository $categories,
		private readonly UnitRepository $units,
		private readonly PhotoStorageService $photos,
		private readonly IngredientRepository $ingredientRepository,
		private readonly IngredientMergeService $merger,
	) {
	}


	public function rejectImport(int $legacyId, string $reason, ?int $targetId, ?string $note): array
	{
		if (!isset(ImportRepository::RejectionReasons[$reason])) {
			throw new \InvalidArgumentException('Neznámý důvod vyřazení.');
		}
		if (($reason === 'duplicate') !== ($targetId !== null)) {
			throw new \InvalidArgumentException('Pouze u duplicity je nutné uvést duplicate_of_recipe_id.');
		}
		$note = Strings::trim($note ?? '');
		if (Strings::length($note) > 500) {
			throw new \InvalidArgumentException('Poznámka může mít nejvýše 500 znaků.');
		}

		return $this->db->transaction(function () use ($legacyId, $reason, $targetId, $note): array {
			$changed = $this->db->query(
				"UPDATE recipe_imports SET status = 'skipped'
				 WHERE legacy_id = ? AND status = 'pending' AND recipe_id IS NULL", $legacyId,
			);
			if (!$changed->getRowCount()) {
				throw new \DomainException('Import neexistuje nebo už není ve frontě ke zpracování.');
			}
			if ($targetId !== null && !$this->db->fetchField(
				'SELECT id FROM recipes WHERE id = ? AND is_published = 1 LOCK IN SHARE MODE', $targetId,
			)) {
				throw new \DomainException('Cílový recept neexistuje nebo není zveřejněný.');
			}
			$data = [
				'legacy_id' => $legacyId,
				'reason' => $reason,
				'duplicate_of_recipe_id' => $targetId,
				'note' => $note === '' ? null : $note,
			];
			$this->db->query('INSERT INTO recipe_import_rejections', $data);
			return $data + ['status' => 'skipped'];
		});
	}


	public function pending(int $limit, int $after): array
	{
		$items = $this->db->fetchAll(
			"SELECT legacy_id, title, slug, category_ids, ingredients, procedure_text, notes, servings,
				preparation_time, views, votes_up, votes_down, has_photo
			 FROM recipe_imports WHERE status = 'pending' AND recipe_id IS NULL AND legacy_id > ?
			 ORDER BY legacy_id LIMIT ?", $after, $limit + 1,
		);
		$more = count($items) > $limit;
		if ($more) {
			array_pop($items);
		}
		return ['items' => $items, 'nextAfter' => $more ? end($items)->legacy_id : null];
	}


	public function published(string $query, ?int $categoryId, int $limit, int $after): array
	{
		$where = ['r.is_published = 1', 'r.id > ?'];
		$params = [$after];
		if ($categoryId !== null) {
			$where[] = 'EXISTS (SELECT 1 FROM recipe_categories rc WHERE rc.recipe_id = r.id AND rc.category_id = ?)';
			$params[] = $categoryId;
		}
		$terms = preg_split('~\s+~u', $query, -1, PREG_SPLIT_NO_EMPTY);
		foreach (array_unique($terms) as $term) {
			$where[] = "(LOCATE(?, CONCAT_WS(' ', r.title, r.slug, r.ingredients) COLLATE utf8mb4_general_ci) > 0
				OR EXISTS (SELECT 1 FROM recipe_ingredients i LEFT JOIN ingredients c ON c.id = i.ingredient_id
					WHERE i.recipe_id = r.id AND LOCATE(?, COALESCE(c.name, i.name, i.ingredient)) > 0))";
			array_push($params, $term, $term);
		}
		$params[] = $limit + 1;
		$items = PhotoStorageService::expand('recipes', $this->db->fetchAll(
			'SELECT r.id, r.title, r.slug, r.preparation_minutes AS minutes, r.servings, r.difficulty, r.image_path
			 FROM recipes r WHERE ' . implode(' AND ', $where) . ' ORDER BY r.id LIMIT ?',
			...$params,
		));
		$more = count($items) > $limit;
		if ($more) {
			array_pop($items);
		}
		return ['items' => $items, 'nextAfter' => $more ? (int) end($items)->id : null];
	}


	public function catalog(): array
	{
		return [
			'sections' => $this->categories->sections(),
			'categories' => $this->categories->list(),
			'units' => array_values(array_filter($this->units->list(), fn($u) => $u->is_active)),
			'difficulty' => RecipeDifficulty::labels(),
		];
	}


	public function detail(int $id): array
	{
		$row = $this->recipes->find($id) ?? throw new BadRequestException('Recept nenalezen.', 404);
		return [
			'id' => $id,
			'title' => $row->title,
			'slug' => $row->slug,
			'minutes' => $row->preparation_minutes,
			'servings' => $row->servings,
			'difficulty' => $row->difficulty,
			'description' => $row->description_html ?? RecipeText::fromPlain($row->description),
			'instructions' => RecipeProcedure::fromRecipe($row->instructions, $row->instructions_html),
			'nutrition' => $this->recipes->nutrition($id),
			'ingredients' => array_map(static fn($item) => [
				'name' => $item->name,
				'unit' => $item->unit,
				'quantity' => $item->quantity,
			], $this->recipes->ingredients($id)),
			'categories' => array_column($this->categories->forRecipe($id), 'id'),
			'photos' => $this->recipes->photos($id),
			'published' => (bool) $row->is_published,
		];
	}


	public function mergeIngredients(int $sourceId, int $targetId, bool $dryRun): array
	{
		return $this->merger->merge($sourceId, $targetId, $dryRun);
	}


	public function listIngredients(string $query, ?bool $approved, bool $missingPhoto, bool $missingKcal, int $limit, int $after): array
	{
		$where = ['id > ?'];
		$params = [$after];
		if ($approved !== null) {
			$where[] = 'is_approved = ?';
			$params[] = (int) $approved;
		}
		if ($missingPhoto) {
			$where[] = "COALESCE(image_path, '') = ''";
		}
		if ($missingKcal) {
			$where[] = 'kcal_per_100g IS NULL';
		}
		foreach (array_unique(preg_split('~\s+~u', $query, -1, PREG_SPLIT_NO_EMPTY)) as $term) {
			$where[] = '(LOCATE(?, name COLLATE utf8mb4_general_ci) > 0 OR EXISTS (
				SELECT 1 FROM ingredient_aliases a WHERE a.ingredient_id = ingredients.id AND LOCATE(?, a.name) > 0
			))';
			array_push($params, $term, $term);
		}
		$params[] = $limit + 1;
		$items = PhotoStorageService::expand('ingredients', $this->db->fetchAll(
			"SELECT ingredients.*, (SELECT grams FROM nutrition_weights
				WHERE ingredient_id = ingredients.id AND recipe_id = 0 AND unit_code = 'ks') AS grams_per_piece
				FROM ingredients WHERE " . implode(' AND ', $where) . ' ORDER BY id LIMIT ?', ...$params,
		));
		$more = count($items) > $limit;
		if ($more) {
			array_pop($items);
		}
		$aliases = [];
		if ($items) {
			foreach ($this->db->query('SELECT ingredient_id, name FROM ingredient_aliases WHERE ingredient_id IN (?) ORDER BY name', array_column($items, 'id')) as $alias) {
				$aliases[$alias->ingredient_id][] = $alias->name;
			}
		}
		return [
			'items' => array_map(fn($row) => $this->ingredientData($row) + ['aliases' => $aliases[$row->id] ?? []], $items),
			'nextAfter' => $more ? (int) end($items)->id : null,
		];
	}


	private function ingredientData(\Nette\Database\Row $row): array
	{
		return [
			'id' => (int) $row->id,
			'name' => $row->name,
			'grams_per_piece' => isset($row->grams_per_piece) ? (float) $row->grams_per_piece : null,
			'kcal_per_100g' => $row->kcal_per_100g === null ? null : (float) $row->kcal_per_100g,
			'nutrition_source' => $row->nutrition_source,
			'macro_source' => $row->macro_source,
			'protein_per_100g' => $row->protein_per_100g === null ? null : (float) $row->protein_per_100g,
			'fat_per_100g' => $row->fat_per_100g === null ? null : (float) $row->fat_per_100g,
			'carbs_per_100g' => $row->carbs_per_100g === null ? null : (float) $row->carbs_per_100g,
			'fiber_per_100g' => $row->fiber_per_100g === null ? null : (float) $row->fiber_per_100g,
			'image_path' => $row->image_path,
			'approved' => (bool) $row->is_approved,
		];
	}


	public function updateIngredient(int $id, array $data, ?FileUpload $photo): array
	{
		if (!$data && !$photo) {
			throw new \InvalidArgumentException('Zadejte alespoň jednu změnu.');
		}
		$previous = null;
		$result = $this->withPhoto($photo, function ($store) use ($id, $data, $photo, &$previous): array {
			$row = $this->db->fetch('SELECT * FROM ingredients WHERE id = ? FOR UPDATE', $id)
				?? throw new BadRequestException('Surovina nebyla nalezena.', 404);
			$fields = $this->ingredientFields($data);
			unset($fields['grams_per_piece']);
			$name = $fields['name'] ?? $row->name;
			if ($fields || $photo) {
				$previous = $this->ingredientRepository->save(
					$id, $fields, $photo ? static fn(int $id) => $store('ingredients', $id, $name) : null,
				);
			}
			return $this->savedIngredient($id, $data);
		});
		if ($previous && !$this->db->fetchField('SELECT 1 FROM ingredients WHERE image_path = ? LIMIT 1', $previous)) {
			$this->photos->remove($previous);
		}
		return $result;
	}


	private function savedIngredient(int $id, array $data): array
	{
		$where = "ingredient_id = ? AND recipe_id = 0 AND unit_code = 'ks'";
		if (array_key_exists('grams_per_piece', $data)) {
			$this->db->query("DELETE FROM nutrition_weights WHERE $where", $id);
			if ($data['grams_per_piece'] !== null) {
				$this->db->query('INSERT INTO nutrition_weights', [
					'ingredient_id' => $id, 'recipe_id' => 0, 'unit_code' => 'ks', 'grams' => $data['grams_per_piece'],
				]);
			}
		}
		$row = $this->ingredientRepository->find($id, false);
		$row->grams_per_piece = $this->db->fetchField("SELECT grams FROM nutrition_weights WHERE $where", $id);
		return $this->ingredientData($row);
	}


	private function ingredientFields(array $data): array
	{
		$this->fields($data, ['name', 'kcal_per_100g', 'nutrition_source', 'macro_source', 'grams_per_piece',
			'protein_per_100g', 'fat_per_100g', 'carbs_per_100g', 'fiber_per_100g']);
		if (isset($data['grams_per_piece'])) {
			$value = $data['grams_per_piece'];
			if ((!is_int($value) && !is_float($value)) || $value <= 0 || $value > 9999999.999 || round($value, 3) != $value) {
				throw new \InvalidArgumentException('Zadejte kladnou hmotnost kusu v gramech s nejvýše třemi desetinnými místy.');
			}
		}
		if (array_key_exists('macro_source', $data)) {
			$data['macro_source'] = $this->text($data['macro_source'], 255);
		}
		foreach (['protein_per_100g', 'fat_per_100g', 'carbs_per_100g', 'fiber_per_100g'] as $key) {
			if (array_key_exists($key, $data)) {
				$value = $data[$key];
				if ((!is_int($value) && !is_float($value)) || $value < 0 || $value > 100 || round($value, 2) != $value) {
					throw new \InvalidArgumentException('Zkontrolujte hodnotu živiny na 100 g.');
				}
			}
		}
		if (array_key_exists('name', $data)) {
			$data['name'] = $this->text($data['name'], 200);
			if ($data['name'] === '') {
				throw new \InvalidArgumentException('Zadejte název suroviny.');
			}
		}
		if (array_key_exists('nutrition_source', $data)) {
			$data['nutrition_source'] = $this->text($data['nutrition_source'], 255);
		}
		if (array_key_exists('kcal_per_100g', $data)) {
			$energy = $data['kcal_per_100g'];
			if ((!is_int($energy) && !is_float($energy)) || !preg_match('~^\d{1,5}(?:\.\d{1,2})?$~D', (string) $energy)) {
				throw new \InvalidArgumentException('Zkontrolujte energii suroviny.');
			}
		}
		return $data;
	}


	public function addIngredient(array $data, ?FileUpload $photo): array
	{
		$data['name'] ??= '';
		$data['nutrition_source'] ??= '';
		if (!isset($data['kcal_per_100g'])) {
			unset($data['kcal_per_100g']);
		}
		$data = $this->ingredientFields($data);
		$name = $data['name'];
		$energy = $data['kcal_per_100g'] ?? null;
		return $this->withPhoto($photo, function ($store) use ($name, $energy, $data): array {
			$this->ingredientRepository->checkAlias($name);
			$this->db->query('INSERT INTO ingredients', [
				'name' => $name,
				'is_approved' => 0,
				'kcal_per_100g' => $energy,
				'nutrition_source' => $data['nutrition_source'],
			] + array_diff_key($data, ['grams_per_piece' => true]));
			$id = (int) $this->db->getInsertId();
			if ($path = $store('ingredients', $id, $name)) {
				$this->db->query('UPDATE ingredients SET image_path = ? WHERE id = ?', PhotoStorageService::filename('ingredients', $id, $path), $id);
			}
			return $this->savedIngredient($id, $data);
		});
	}


	public function save(?int $id, array $data, ?FileUpload $photo): array
	{
		$this->fields($data, ['title', 'slug', 'minutes', 'servings', 'difficulty', 'description', 'instructions', 'ingredients', 'categories', 'legacy_id']);
		foreach ($data as $field => $value) {
			if ($value === null && !in_array($field, ['difficulty', 'servings'], true)) {
				throw new \InvalidArgumentException("Pole $field nesmí být null.");
			}
		}
		if (array_key_exists('legacy_id', $data) && ($id !== null || !is_int($data['legacy_id']) || $data['legacy_id'] < 1)) {
			throw new \InvalidArgumentException('Původní ID lze zadat pouze při vytvoření receptu.');
		}
		return $this->withPhoto($photo, function ($store) use ($id, $data, $photo): array {
			$legacy = $data['legacy_id'] ?? null;
			if ($legacy !== null) {
				$source = $this->db->fetch('SELECT status, recipe_id, servings FROM recipe_imports WHERE legacy_id = ? FOR UPDATE', $legacy)
					?? throw new BadRequestException('Import nenalezen.', 404);
				if (!array_key_exists('servings', $data) && $source->servings > 0) {
					$data['servings'] = (int) $source->servings;
				}
				if ($source->status !== 'pending' || $source->recipe_id !== null) {
					throw new BadRequestException('Import už není ve frontě ke zpracování.', 409);
				}
			}
			$current = $id === null ? null : $this->db->fetch('SELECT title, is_published FROM recipes WHERE id = ? FOR UPDATE', $id);
			if ($id !== null && !$current) {
				throw new BadRequestException('Recept nenalezen.', 404);
			}
			$currentTitle = $current?->title;
			$fields = $this->recipeFields($data, $id === null);
			$categories = $data['categories'] ?? [];
			if (!is_array($categories) || !array_is_list($categories) || array_filter($categories, fn($v) => !is_int($v))
				|| array_diff($categories, array_column($this->categories->list(), 'id'))) {
				throw new \InvalidArgumentException('Zadejte platná ID kategorií.');
			}
			$ingredients = array_key_exists('ingredients', $data) || !$id
				? $this->ingredients($data['ingredients'] ?? []) : null;
			if ($current?->is_published) {
				return $this->revisions->submit(
					$id, $fields, $ingredients, $data['categories'] ?? null,
					$store('recipes', $id, $fields['title'] ?? $currentTitle),
				);
			}
			if ($ingredients !== null) {
				$ingredients = $this->recipes->linkIngredients($ingredients);
			}
			$plan = null;
			if ($photo && $id) {
				$order = array_map(fn($p) => 'p' . $p->id, $this->recipes->photos($id));
				$plan = ['order' => ['u0', ...$order], 'removed' => []];
			}
			$this->recipes->save($id, $fields, $ingredients, function (int $savedId) use (&$id, $store, $fields, $currentTitle): array {
				$id = $savedId;
				$path = $store('recipes', $id, $fields['title'] ?? $currentTitle);
				return $path ? [$path] : [];
			}, $plan, isset($data['categories']) ? array_unique($categories) : null);
			if ($legacy !== null) {
				$this->db->query("UPDATE recipe_imports SET status = 'review', recipe_id = ? WHERE legacy_id = ?", $id, $legacy);
			}
			return $this->detail($id);
		});
	}


	private function recipeFields(array $data, bool $new): array
	{
		$fields = $new ? ['is_published' => 0] : [];
		if ($new || isset($data['title'])) {
			$fields['title'] = $this->text($data['title'] ?? '', 200);
			if ($fields['title'] === '') {
				throw new \InvalidArgumentException('Zadejte název receptu.');
			}
		}
		if ($new || isset($data['slug'])) {
			$slug = $data['slug'] ?? rtrim(substr(Strings::webalize($fields['title']), 0, 160), '-');
			if (!preg_match('~^[a-z0-9]+(?:-[a-z0-9]+)*$~D', $this->text($slug, 160))) {
				throw new \InvalidArgumentException('Neplatná adresa receptu.');
			}
			$fields['slug'] = trim($slug);
		}
		if ($new || isset($data['minutes'])) {
			$minutes = $data['minutes'] ?? null;
			if (!is_int($minutes) || $minutes < 1 || $minutes > 65535) {
				throw new \InvalidArgumentException('Zadejte 1 až 65535 minut.');
			}
			$fields['preparation_minutes'] = $minutes;
		}
		if (array_key_exists('servings', $data)) {
			$servings = $data['servings'];
			if ($servings !== null && (!is_int($servings) || $servings < 1 || $servings > 65535)) {
				throw new \InvalidArgumentException('Zadejte počet porcí od 1 do 65535.');
			}
			$fields['servings'] = $servings;
		}
		if (array_key_exists('difficulty', $data)) {
			if ($data['difficulty'] !== null && !in_array($data['difficulty'], array_keys(RecipeDifficulty::labels()), true)) {
				throw new \InvalidArgumentException('Neplatná náročnost.');
			}
			$fields['difficulty'] = $data['difficulty'];
		}
		if ($new || isset($data['description'])) {
			$html = RecipeText::sanitize($this->text($data['description'] ?? '', 16000));
			$fields['description_html'] = $html;
			$fields['description'] = $this->text(RecipeText::toPlain($html), 2000);
		}
		if ($new || isset($data['instructions'])) {
			$steps = $data['instructions'] ?? [];
			if (is_array($steps) && is_string($steps[0] ?? null)) {
				$steps = [['title' => '', 'steps' => $steps]];
			}
			$sections = RecipeProcedure::clean(json_encode($steps, JSON_THROW_ON_ERROR));
			if (!$sections) {
				throw new \InvalidArgumentException('Zadejte postup.');
			}
			$fields['instructions'] = json_encode($sections, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
			$fields['instructions_html'] = null;
		}
		return $fields;
	}


	private function ingredients(mixed $rows): array
	{
		if (!is_array($rows) || !array_is_list($rows) || !$rows || count($rows) > 200) {
			throw new \InvalidArgumentException('Zadejte 1 až 200 surovin.');
		}
		foreach ($rows as $i => $item) {
			if (!is_array($item) || !is_string($item['name'] ?? null) || trim($item['name']) === '') {
				throw new \InvalidArgumentException('Chybí název suroviny.');
			}
			$this->fields($item, ['name', 'quantity', 'unit']);
			foreach (['quantity', 'unit'] as $field) {
				$rows[$i][$field] ??= '';
			}
			if (is_numeric($rows[$i]['quantity'])) {
				$rows[$i]['quantity'] = (string) $rows[$i]['quantity'];
			}
		}
		return RecipeIngredients::parse(json_encode($rows, JSON_THROW_ON_ERROR), [], array_column($this->units->list(), null, 'code'));
	}


	private function fields(array $data, array $allowed): void
	{
		if ($unknown = array_diff(array_keys($data), $allowed)) {
			throw new \InvalidArgumentException('Neznámé pole: ' . reset($unknown));
		}
	}


	private function text(mixed $value, int $limit): string
	{
		if (!is_string($value) || Strings::length($value) > $limit) {
			throw new \InvalidArgumentException("Očekáván text do $limit znaků.");
		}
		return trim($value);
	}


	private function withPhoto(?FileUpload $photo, \Closure $save): array
	{
		$path = null;
		try {
			return $this->db->transaction(function () use ($save, $photo, &$path): array {
				return $save(function (string $collection, int $id, string $title = '') use ($photo, &$path): ?string {
					if (!$photo) {
						return null;
					}
					try {
						return $path = $this->photos->store($photo, $collection, $id, $title);
					} catch (\Exception $e) {
						throw new \DomainException('Fotografii nelze uložit. Zkontrolujte rozměry a formát.', previous: $e);
					}
				});
			});
		} catch (\Throwable $e) {
			$this->photos->remove($path);
			throw $e;
		}
	}
}
