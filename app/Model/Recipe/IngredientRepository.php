<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;
use Nette\Database\Row;


final class IngredientRepository
{
	public function __construct(private readonly Connection $database)
	{
	}


	public static function slug(string $name): string
	{
		return rtrim(substr(\Nette\Utils\Strings::webalize($name), 0, 160), '-') ?: 'surovina';
	}


	public function findMerged(int $id): ?Row
	{
		return PhotoStorageService::expand('ingredients', $this->database->fetch(
			'SELECT i.* FROM ingredient_aliases a JOIN ingredients i ON i.id = a.ingredient_id
			 WHERE a.source_id = ? AND i.is_approved = 1', $id,
		));
	}


	public function checkAlias(string $name): void
	{
		$id = $this->database->fetchField('SELECT ingredient_id FROM ingredient_aliases WHERE name = ? LIMIT 1 LOCK IN SHARE MODE', $name);
		if ($id !== null) {
			throw new \DomainException("Tento název je aliasem suroviny #$id.");
		}
	}


	public function count(?bool $approved = true, string $query = ''): int
	{
		[$where, $params] = $this->filter($approved, $query);
		return (int) $this->database->fetchField('SELECT COUNT(*) FROM ingredients' . $where, ...$params);
	}


	public function page(int $limit, int $offset, ?bool $approved = true, string $query = ''): array
	{
		[$where, $params] = $this->filter($approved, $query);
		return PhotoStorageService::expand('ingredients', $this->database->fetchAll(
			'SELECT * FROM ingredients' . $where . ' ORDER BY is_approved, name, id LIMIT ? OFFSET ?',
			...[...$params, $limit, $offset],
		));
	}


	private function filter(?bool $approved, string $query): array
	{
		$conditions = [];
		$params = [];
		if ($approved !== null) {
			$conditions[] = 'is_approved = ?';
			$params[] = (int) $approved;
		}
		if ($query !== '') {
			$conditions[] = 'LOCATE(?, name) > 0';
			$params[] = $query;
		}
		return [$conditions ? ' WHERE ' . implode(' AND ', $conditions) : '', $params];
	}


	public function list(): array
	{
		return PhotoStorageService::expand('ingredients', $this->database->fetchAll('SELECT * FROM ingredients ORDER BY name'));
	}


	public function find(int $id, bool $approvedOnly = true): ?Row
	{
		return PhotoStorageService::expand('ingredients', $this->database->fetch('SELECT * FROM ingredients WHERE id = ?' . ($approvedOnly ? ' AND is_approved = 1' : ''), $id));
	}

	public function isUsedInRecipes(int $id): bool
	{
		return $this->database->fetchField('SELECT 1 FROM recipe_ingredients WHERE ingredient_id = ? LIMIT 1', $id) !== null;
	}


	/** @return string|null|false Removed photo path, or false if the ingredient no longer exists. */
	public function delete(int $id): string|null|false
	{
		return $this->database->transaction(function () use ($id): string|null|false {
			$ingredient = PhotoStorageService::expand('ingredients', $this->database->fetch('SELECT id, name, image_path FROM ingredients WHERE id = ? FOR UPDATE', $id));
			if ($ingredient === null) {
				return false;
			}

			$this->database->query('UPDATE recipe_ingredients SET name = ? WHERE ingredient_id = ?', $ingredient->name, $id);
			$this->database->query('DELETE FROM ingredients WHERE id = ?', $id);
			return $ingredient->image_path;
		});
	}


	/** @return string|null|false Replaced photo path, or false if the ingredient no longer exists. */
	public function save(?int $id, array $values, ?\Closure $storePhoto = null): string|null|false
	{
		return $this->database->transaction(function () use ($id, $values, $storePhoto): string|null|false {
			if (isset($values['name'])) {
				$this->checkAlias($values['name']);
			}
			if ($id === null) {
				$this->database->query('INSERT INTO ingredients', $values);
				if ($storePhoto !== null) {
					$id = (int) $this->database->getInsertId();
					$this->database->query('UPDATE ingredients SET image_path = ? WHERE id = ?', PhotoStorageService::filename('ingredients', $id, $storePhoto($id)), $id);
				}
				return null;
			}

			$previous = PhotoStorageService::expand('ingredients', $this->database->fetch('SELECT id, image_path FROM ingredients WHERE id = ? FOR UPDATE', $id));
			if ($previous === null) {
				return false;
			}
			if ($storePhoto !== null) {
				$values['image_path'] = PhotoStorageService::filename('ingredients', $id, $storePhoto($id));
			}
			$this->database->query('UPDATE ingredients SET ? WHERE id = ?', $values, $id);
			if (isset($values['name'])) {
				$this->database->query('UPDATE recipe_ingredients SET pantry_name = ? WHERE ingredient_id = ?',
					PantryService::name($values['name']), $id);
			}
			return array_key_exists('image_path', $values) ? $previous->image_path : null;
		});
	}
}
