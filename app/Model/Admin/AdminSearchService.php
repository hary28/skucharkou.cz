<?php declare(strict_types=1);

namespace App\Model\Admin;

use Nette\Database\Connection;
use Nette\Utils\Strings;


final class AdminSearchService
{
	public function __construct(private readonly Connection $database)
	{
	}


	private function searchQuery(string $type, string $query): array
	{
		[$select, $haystack] = match ($type) {
			'recipes' => [
				"SELECT id, title, IF(is_published = 1, 'Publikováno', 'Koncept') AS detail FROM recipes",
				"CONCAT_WS(' ', title, slug, description, ingredients)",
			],
			'ingredients' => [
				"SELECT id, name AS title, COALESCE(CONCAT(kcal_per_100g, ' kcal / 100 g'), '') AS detail FROM ingredients",
				'name',
			],
			'users' => ['SELECT id, name AS title, email AS detail FROM users', "CONCAT_WS(' ', name, email)"],
			'units' => ['SELECT code AS id, label AS title, code AS detail FROM units', "CONCAT_WS(' ', label, code)"],
		};
		$terms = array_slice(preg_split('~\s+~u', $query, flags: PREG_SPLIT_NO_EMPTY), 0, 8);
		if ($terms === []) {
			return [];
		}

		// Only the fixed definitions above provide SQL fragments. All search terms are bound.
		$condition = "LOCATE(?, $haystack COLLATE utf8mb4_unicode_ci) > 0";
		$where = implode(' AND ', array_fill(0, count($terms), $condition));
		return [$select, $where, $terms];
	}


	public function count(string $type, string $query): int
	{
		$parts = $this->searchQuery($type, $query);
		if (!$parts) {
			return 0;
		}
		[$select, $where, $terms] = $parts;
		return (int) $this->database->fetchField("SELECT COUNT(*) FROM ($select WHERE $where) matches_found", ...$terms);
	}


	/** @return list<array{id: int|string, title: string, detail: string}> */
	public function find(string $type, string $query, int $limit, int $offset = 0): array
	{
		$parts = $this->searchQuery($type, $query);
		if (!$parts) {
			return [];
		}
		[$select, $where, $terms] = $parts;
		$limit = min(51, max(1, $limit));
		$offset = max(0, $offset);
		$rows = $this->database->fetchAll(
			"$select WHERE $where ORDER BY LOCATE(?, title COLLATE utf8mb4_unicode_ci) = 1 DESC, title, id LIMIT $limit OFFSET $offset",
			...array_merge($terms, [$query]),
		);
		return array_map(static fn($row): array => [
			'id' => $type === 'units' ? $row->id : (int) $row->id,
			'title' => $row->title,
			'detail' => $row->detail,
		], $rows);
	}
}
