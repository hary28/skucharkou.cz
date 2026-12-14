<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;
use Nette\Database\Row;
use Nette\Utils\Strings;


final class IngredientMergeService
{
	public function __construct(
		private readonly Connection $db,
		private readonly RecipeRevisionRepository $revisions,
	) {
	}


	public function merge(int $sourceId, int $targetId, bool $dryRun): array
	{
		if ($sourceId === $targetId) {
			throw new \DomainException('Zdroj a cíl musí být různé suroviny.');
		}

		return $this->db->transaction(function () use ($sourceId, $targetId, $dryRun): array {
			$rows = array_column(PhotoStorageService::expand('ingredients', $this->db->fetchAll(
				'SELECT * FROM ingredients WHERE id IN (?) ORDER BY id FOR UPDATE', [$sourceId, $targetId],
			)), null, 'id');
			$source = $rows[$sourceId] ?? throw new \DomainException('Zdrojová surovina neexistuje.');
			$target = $rows[$targetId] ?? throw new \DomainException('Cílová surovina neexistuje.');
			$fill = [];
			if (!$target->image_path && $source->image_path) {
				$fill['image_path'] = PhotoStorageService::filename('ingredients', $targetId, $source->image_path);
			}
			if ($target->kcal_per_100g === null && $source->kcal_per_100g !== null) {
				$fill['kcal_per_100g'] = $source->kcal_per_100g;
			}
			if (trim($target->nutrition_source) === '' && trim($source->nutrition_source) !== ''
				&& ($target->kcal_per_100g === null || $target->kcal_per_100g === $source->kcal_per_100g)) {
				$fill['nutrition_source'] = $source->nutrition_source;
			}

			$names = $this->db->fetchPairs('SELECT source_id, name FROM ingredient_aliases WHERE ingredient_id = ? FOR UPDATE', $sourceId);
			$names[$sourceId] = $source->name;
			$links = $this->db->fetchAll(
				'SELECT * FROM recipe_ingredients WHERE ingredient_id = ?
				 OR (ingredient_id IS NULL AND name IN (?)) ORDER BY recipe_id, position FOR UPDATE',
				$sourceId, array_values($names),
			);
			$recipeIds = array_unique(array_column($links, 'recipe_id'));
			$affected = $recipeIds;
			if (isset($fill['kcal_per_100g'])) {
				$affected = array_unique([...$affected, ...array_column($this->db->fetchAll(
					'SELECT DISTINCT recipe_id FROM recipe_ingredients WHERE ingredient_id = ?', $targetId,
				), 'recipe_id')]);
			}
			if ($affected) {
				$this->db->fetchAll('SELECT id FROM recipes WHERE id IN (?) ORDER BY id FOR UPDATE', array_values($affected));
			}
			[$count, $refresh] = $this->rewriteRevisions($names, $target, $affected, $dryRun);
			$result = [
				'dry_run' => $dryRun,
				'source' => (array) $source,
				'target' => (array) $target,
				'fill' => $fill,
				'aliases' => array_values($names),
				'recipes' => count($recipeIds),
				'items' => count($links),
				'revisions' => $count,
			];
			if ($dryRun) {
				return $result;
			}

			if ($fill) {
				$this->db->query('UPDATE ingredients SET ? WHERE id = ?', $fill, $targetId);
			}
			foreach ($links as $link) {
				$this->db->query('UPDATE recipe_ingredients SET ? WHERE recipe_id = ? AND position = ?', [
					'ingredient_id' => $targetId,
					'name' => $target->name,
					'ingredient' => RecipeIngredients::renamedLine((array) $link, $target->name),
					'pantry_name' => PantryService::name($target->name),
				], $link->recipe_id, $link->position);
			}
			foreach ($recipeIds as $recipeId) {
				$lines = $this->db->fetchPairs('SELECT position, ingredient FROM recipe_ingredients WHERE recipe_id = ? ORDER BY position', $recipeId);
				$text = implode("\n", $lines);
				if (strlen($text) > 65535) {
					throw new \DomainException("Seznam surovin receptu #$recipeId je po sloučení příliš dlouhý.");
				}
				$this->db->query('UPDATE recipes SET ingredients = ? WHERE id = ?', $text, $recipeId);
			}
			foreach ($refresh as $id => $recipeId) {
				$this->revisions->refreshMergeBase($id, $recipeId);
			}
			$this->db->query('UPDATE ingredient_aliases SET ingredient_id = ? WHERE ingredient_id = ?', $targetId, $sourceId);
			$this->db->query('INSERT INTO ingredient_aliases', [
				'source_id' => $sourceId, 'ingredient_id' => $targetId, 'name' => $source->name,
			]);
			$this->db->query('DELETE FROM ingredients WHERE id = ?', $sourceId);
			return $result;
		});
	}


	private function rewriteRevisions(array $names, Row $target, array $affected, bool $dryRun): array
	{
		$affected = array_flip($affected);
		$keys = array_flip(array_map(static fn($name) => Strings::lower($name), $names));
		$refresh = [];
		$count = $after = 0;
		do {
			$batch = $this->db->fetchAll('SELECT * FROM recipe_revisions WHERE id > ? ORDER BY id LIMIT 100 FOR UPDATE', $after);
			foreach ($batch as $revision) {
				$after = $revision->id;
				$changes = [];
				// Rebase only proposals which were valid immediately before this merge.
				$current = $revision->status === 'review' && isset($affected[$revision->recipe_id])
					&& $this->revisions->isCurrent($revision);
				if ($current) {
					$refresh[$revision->id] = $revision->recipe_id;
				}
				foreach ($current ? ['proposal'] : ['original', 'proposal'] as $field) {
					$data = json_decode($revision->$field, true, flags: JSON_THROW_ON_ERROR);
					$changed = false;
					$lines = explode("\n", $data['ingredients'] ?? '');
					foreach ($data['items'] ?? [] as $i => $item) {
						$match = isset($item['ingredient_id'])
							? isset($names[$item['ingredient_id']])
							: isset($keys[Strings::lower(trim($item['name']))]);
						if (!$match) {
							continue;
						}
						$changed = true;
						$data['items'][$i]['name'] = $target->name;
						if (array_key_exists('ingredient_id', $item)) {
							$data['items'][$i]['ingredient_id'] = $target->id;
						}
						if (isset($item['ingredient'])) {
							$data['items'][$i]['ingredient'] = RecipeIngredients::renamedLine($item, $target->name);
						}
						if (isset($data['ingredients'], $lines[$i])) {
							$lines[$i] = RecipeIngredients::renamedLine(['ingredient' => $lines[$i]] + $item, $target->name);
						}
					}
					if ($changed) {
						if (isset($data['ingredients'])) {
							$data['ingredients'] = implode("\n", $lines);
						}
						$changes[$field] = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
					}
				}
				if ($changes || $current) {
					$count++;
				}
				if ($changes && !$dryRun) {
					$this->db->query('UPDATE recipe_revisions SET ? WHERE id = ?', $changes, $revision->id);
				}
			}
		} while (count($batch) === 100);
		return [$count, $refresh];
	}
}
