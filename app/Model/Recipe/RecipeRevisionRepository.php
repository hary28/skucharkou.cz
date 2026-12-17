<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;
use Nette\Database\Row;


final class RecipeRevisionRepository
{
	public const States = ['review' => 'Ke schválení', 'approved' => 'Schválené', 'rejected' => 'Zamítnuté'];


	public function __construct(
		private readonly Connection $db,
		private readonly RecipeRepository $recipes,
		private readonly CategoryRepository $categories,
		private readonly PhotoStorageService $photos,
	) {
	}


	public function counts(): array
	{
		return $this->db->fetchPairs('SELECT status, COUNT(*) FROM recipe_revisions GROUP BY status');
	}


	public function page(string $status, int $limit, int $offset): array
	{
		return PhotoStorageService::expand('recipes', $this->db->fetchAll(
			'SELECT v.id, v.recipe_id, v.created_at, v.image_path, r.title, r.image_path AS cover
			 FROM recipe_revisions v JOIN recipes r ON r.id = v.recipe_id
			 WHERE v.status = ? ORDER BY v.id DESC LIMIT ? OFFSET ?', $status, $limit, $offset,
		));
	}


	public function find(int $id): ?Row
	{
		return PhotoStorageService::expand('recipes', $this->db->fetch('SELECT * FROM recipe_revisions WHERE id = ?', $id));
	}


	/** The caller already holds the recipe lock. */
	public function submit(int $id, array $fields, ?array $ingredients, ?array $categories, ?string $photo): array
	{
		$base = $this->snapshot($id);
		if (!$base['is_published']) {
			throw new \DomainException('Recept už není publikovaný.');
		}
		if (isset($fields['slug'])) {
			$this->recipes->checkRedirectOwner($fields['slug'], $id);
		}
		if (isset($fields['slug']) && $this->db->fetchField('SELECT id FROM recipes WHERE slug = ? AND id <> ?', $fields['slug'], $id)) {
			throw new \DomainException('Recept s touto adresou už existuje.');
		}
		if ($ingredients !== null) {
			$fields['items'] = $this->recipes->resolveAliases($ingredients);
		}
		if ($categories !== null) {
			$fields['categories'] = $this->recipes->completeCategories($categories, true);
		}
		if ($photo !== null) {
			$fields['image_path'] = PhotoStorageService::filename('recipes', $id, $photo);
		}
		$this->db->query('INSERT INTO recipe_revisions', [
			'recipe_id' => $id,
			'base_hash' => $this->fingerprint($base),
			'original' => $this->encodeOriginal($base),
			'proposal' => json_encode($fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
			'image_path' => PhotoStorageService::filename('recipes', $id, $photo),
		]);
		return [
			'id' => $id,
			'revision_id' => (int) $this->db->getInsertId(),
			'status' => 'review',
			'applied' => false,
			'message' => 'Návrh čeká na schválení. Veřejný recept se nezměnil.',
		];
	}


	public function comparison(Row $revision): array
	{
		$old = json_decode($revision->original, true, flags: JSON_THROW_ON_ERROR);
		$patch = json_decode($revision->proposal, true, flags: JSON_THROW_ON_ERROR);
		if (isset($patch['image_path'])) {
			$old['image_path'] = PhotoStorageService::path('recipes', (int) $revision->recipe_id, $old['image_path'] ?? null);
			$patch['image_path'] = PhotoStorageService::path('recipes', (int) $revision->recipe_id, $patch['image_path']);
		}
		$new = array_replace($old, $patch);
		$names = array_column($this->categories->list(), 'name', 'id');
		$changes = [];
		foreach ([
			'title' => 'Název', 'slug' => 'Adresa', 'preparation_minutes' => 'Čas v minutách',
			'servings' => 'Počet porcí', 'difficulty' => 'Náročnost', 'description_html' => 'Popis',
			'items' => 'Suroviny', 'instructions' => 'Postup', 'categories' => 'Kategorie',
			'image_path' => 'Hlavní fotografie',
		] as $key => $label) {
			if (array_key_exists($key, $patch)) {
				$changes[$key] = [
					'label' => $label,
					'before' => $this->display($key, $old, $names),
					'after' => $this->display($key, $new, $names),
				];
			}
		}
		return $changes;
	}


	/** Called only for locked, current revisions during an ingredient merge. */
	public function refreshMergeBase(int $revisionId, int $recipeId): void
	{
		$base = $this->snapshot($recipeId);
		$this->db->query('UPDATE recipe_revisions SET ? WHERE id = ?', [
			'original' => $this->encodeOriginal($base),
			'base_hash' => $this->fingerprint($base),
		], $revisionId);
	}


	public function isCurrent(Row $revision): bool
	{
		return hash_equals($revision->base_hash, $this->fingerprint($this->snapshot((int) $revision->recipe_id)));
	}


	public function decide(int $id, int $userId, bool $approve): void
	{
		$discard = $this->db->transaction(function () use ($id, $userId, $approve): ?string {
			$this->db->fetchField('SELECT id FROM recipes WHERE id =
				(SELECT recipe_id FROM recipe_revisions WHERE id = ?) FOR UPDATE', $id);
			$row = PhotoStorageService::expand('recipes', $this->db->fetch('SELECT * FROM recipe_revisions WHERE id = ? FOR UPDATE', $id));
			if (!$row || $row->status !== 'review') {
				throw new \DomainException('Tato revize už nečeká na schválení.');
			}
			if ($approve) {
				if (!$this->isCurrent($row)) {
					throw new \DomainException('Recept se od vytvoření revize změnil. Požádejte o nový návrh.');
				}
				$this->apply($row);
			}
			$this->db->query('UPDATE recipe_revisions SET status = ?, decided_by = ?, decided_at = NOW(),
				image_path = NULL WHERE id = ?', $approve ? 'approved' : 'rejected', $userId, $id);
			return $approve ? null : $row->image_path;
		});
		if ($discard !== null) {
			$this->photos->remove($discard);
		}
	}


	private function apply(Row $row): void
	{
		$id = (int) $row->recipe_id;
		$fields = json_decode($row->proposal, true, flags: JSON_THROW_ON_ERROR);
		$items = isset($fields['items']) ? $this->recipes->linkIngredients($fields['items']) : null;
		$categories = $fields['categories'] ?? null;
		unset($fields['items'], $fields['categories'], $fields['image_path']);
		$fields['is_published'] = 1;
		$plan = null;
		$uploads = [];
		if ($row->image_path !== null) {
			if (!is_file(dirname(__DIR__, 3) . '/www/' . $row->image_path)) {
				throw new \DomainException('Navržená fotografie chybí.');
			}
			$uploads[] = $row->image_path;
			$order = array_map(static fn($photo) => 'p' . $photo->id, $this->recipes->photos($id));
			$plan = ['order' => ['u0', ...$order], 'removed' => []];
		}

		// Older recipes may have a cover without a gallery entry.
		$original = json_decode($row->original, true, flags: JSON_THROW_ON_ERROR);
		if (!$original['gallery'] && !empty($original['image_path'])) {
			$uploads[] = PhotoStorageService::path('recipes', $id, $original['image_path']);
			$plan = null;
		}
		$this->recipes->save($id, $fields, $items, static fn() => $uploads, $plan, $categories);
	}


	private function snapshot(int $id): array
	{
		$row = $this->recipes->find($id) ?? throw new \DomainException('Recept už neexistuje.');
		$data = (array) $row;
		unset($data['view_count']);
		$data['items'] = $this->recipes->ingredients($id);
		$data['categories'] = array_column($this->categories->forRecipe($id), 'id');
		$data['gallery'] = array_column($this->recipes->photos($id), 'image_path');
		return $data;
	}


	/** Keep the fingerprint based on public paths so pending revisions stay valid. */
	private function encodeOriginal(array $base): string
	{
		$id = (int) $base['id'];
		$base['image_path'] = PhotoStorageService::filename('recipes', $id, $base['image_path']);
		$base['gallery'] = array_map(static fn($path) => PhotoStorageService::filename('recipes', $id, $path), $base['gallery']);
		return json_encode($base, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
	}


	private function fingerprint(array $snapshot): string
	{
		return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
	}


	private function display(string $key, array $data, array $names): string
	{
		$value = $data[$key];
		return match ($key) {
			'difficulty' => RecipeDifficulty::cardLabel($value) ?? 'Neuvedeno',
			'description_html' => $value ?? RecipeText::fromPlain($data['description']),
			'categories' => implode(', ', array_map(static fn($id) => $names[$id] ?? "#$id", $value)),
			'items' => implode("\n", array_map(static fn($item) => trim(implode(' ', [
				$item['quantity'], $item['unit'], $item['name'],
			])), $value)),
			'instructions' => implode("\n\n", array_map(static fn($section) => trim(
				$section['title'] . "\n" . implode("\n", array_map(RecipeText::toPlain(...), $section['steps']))
			), RecipeProcedure::fromRecipe($value, $data['instructions_html']))),
			default => (string) ($value ?? 'Neuvedeno'),
		};
	}
}
