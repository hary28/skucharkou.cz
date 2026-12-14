<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;
use Nette\Database\Row;


final class CategoryRepository
{
	public function __construct(private readonly Connection $database)
	{
	}


	public function sections(): array
	{
		return $this->database->fetchAll('SELECT code, name, assignment_rule FROM category_sections ORDER BY sort_order');
	}


	public function list(bool $publishedOnly = false): array
	{
		$filter = $publishedOnly
			? ' WHERE EXISTS (SELECT 1 FROM recipe_categories rc JOIN recipes r ON r.id = rc.recipe_id
				WHERE rc.category_id = c.id AND r.is_published = 1)'
			: '';
		return PhotoStorageService::expand('categories', $this->database->fetchAll(
			'SELECT c.id, c.name, c.slug, c.icon, c.image_path, c.parent_id, c.section_code, s.name AS section_name
			 FROM categories c LEFT JOIN category_sections s ON s.code = c.section_code
			 LEFT JOIN categories parent ON parent.id = c.parent_id' . $filter . '
			 ORDER BY s.sort_order, COALESCE(parent.sort_order, c.sort_order), COALESCE(c.parent_id, c.id),
			 c.parent_id IS NOT NULL, c.sort_order, c.id',
		));
	}


	public static function grouped(array $categories): array
	{
		$groups = [];
		foreach ($categories as $category) {
			$groups[$category->section_name ?? 'Nezařazené'][] = $category;
		}
		return $groups;
	}


	public function menuGroups(): array
	{
		return self::grouped(PhotoStorageService::expand('categories', $this->database->fetchAll(
			'SELECT c.id, c.name, c.slug, c.icon, c.image_path, c.section_code, s.name AS section_name, s.tab_label
			 FROM categories c JOIN category_sections s ON s.code = c.section_code
			 WHERE c.parent_id IS NULL ORDER BY s.sort_order, c.sort_order, c.id',
		)));
	}


	public function featured(): array
	{
		return PhotoStorageService::expand('categories', $this->database->fetchAll('SELECT id, name, slug, icon, image_path FROM categories
			WHERE icon IS NOT NULL ORDER BY icon, id LIMIT 8'));
	}


	public function find(int $id): ?Row
	{
		return PhotoStorageService::expand('categories', $this->database->fetch('SELECT * FROM categories WHERE id = ?', $id));
	}


	public function forRecipe(int $id): array
	{
		return $this->database->fetchAll(
			'SELECT c.name, c.id, c.slug FROM categories c JOIN recipe_categories rc ON c.id = rc.category_id
			 WHERE rc.recipe_id = ? ORDER BY c.id', $id,
		);
	}


	public function findBySlug(string $slug): ?Row
	{
		return PhotoStorageService::expand('categories', $this->database->fetch('SELECT * FROM categories WHERE slug = ?', $slug));
	}


	public function save(?int $id, array $fields, ?\Closure $storePhoto): ?string
	{
		return $this->database->transaction(function () use ($id, $fields, $storePhoto): ?string {
			$parentId = $fields['parent_id'] ?? null;
			if ($parentId !== null) {
				$parent = $this->lock((int) $parentId);
				if ($parent->parent_id !== null || $parent->section_code !== $fields['section_code'] || $id === (int) $parentId) {
					throw new \DomainException('Vyberte nadřazenou kategorii ze stejné sekce.');
				}
			}
			if ($id && $this->database->fetchField('SELECT id FROM categories WHERE parent_id = ? LIMIT 1', $id)
				&& ($parentId !== null || $this->lock($id)->section_code !== $fields['section_code'])) {
				throw new \DomainException('Nejprve přesuňte podkategorie.');
			}
			$previous = null;
			if ($id === null) {
				$this->database->query('INSERT INTO categories', $fields);
				$id = (int) $this->database->getInsertId();
			} else {
				$previous = $this->lock($id)->image_path;
				$this->database->query('UPDATE categories SET ? WHERE id = ?', $fields, $id);
			}
			if ($storePhoto !== null) {
				$this->database->query('UPDATE categories SET image_path = ? WHERE id = ?', PhotoStorageService::filename('categories', $id, $storePhoto($id)), $id);
			}
			return $storePhoto !== null || array_key_exists('image_path', $fields) ? $previous : null;
		});
	}


	public function delete(int $id): ?string
	{
		return $this->database->transaction(function () use ($id): ?string {
			$previous = $this->lock($id)->image_path;
			if ($this->database->fetchField('SELECT id FROM categories WHERE parent_id = ? LIMIT 1', $id)) {
				throw new \DomainException('Nejprve přesuňte nebo odeberte podkategorie.');
			}
			$this->database->query('DELETE FROM categories WHERE id = ?', $id);
			return $previous;
		});
	}


	private function lock(int $id): Row
	{
		return PhotoStorageService::expand('categories', $this->database->fetch('SELECT id, image_path, parent_id, section_code FROM categories WHERE id = ? FOR UPDATE', $id))
			?? throw new \DomainException('Kategorie už neexistuje.');
	}
}
