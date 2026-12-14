<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;
use Nette\Database\Row;


final class ImportRepository
{
	public const RejectionReasons = [
		'duplicate' => 'Duplicitní recept',
		'low_quality' => 'Nekvalitní recept',
		'incomplete' => 'Neúplný recept',
		'invalid' => 'Nesmyslný recept',
		'low_potential' => 'Nízký potenciál návštěvnosti',
	];

	public const States = [
		'pending' => 'Ke zpracování',
		'processing' => 'Zpracovává se',
		'review' => 'Ke schválení',
		'done' => 'Dokončeno',
		'duplicate' => 'Možná duplicita',
		'failed' => 'Chyba',
		'skipped' => 'Vyřazeno',
	];


	public function __construct(private readonly Connection $db)
	{
	}


	public function counts(): array
	{
		return $this->db->fetchPairs('SELECT status, COUNT(*) FROM recipe_imports GROUP BY status');
	}


	public function find(int $id): ?Row
	{
		return $this->db->fetch('SELECT i.*, x.reason, x.note, x.duplicate_of_recipe_id, x.rejected_at
			FROM recipe_imports i LEFT JOIN recipe_import_rejections x USING (legacy_id) WHERE legacy_id = ?', $id);
	}


	public function search(string $q, string $status, int $page, int $limit): array
	{
		$where = ' WHERE 1=1';
		$params = [];
		if ($status !== '') {
			$where .= ' AND status = ?';
			$params[] = $status;
		}
		if ($q !== '') {
			$where .= ' AND (LOCATE(?, title) > 0 OR legacy_id = ?)';
			$params[] = $q;
			$params[] = ctype_digit($q) ? (int) $q : 0;
		}
		$total = (int) $this->db->fetchField('SELECT COUNT(*) FROM recipe_imports' . $where, ...$params);
		$page = max(1, min($page, (int) ceil($total / $limit)));
		$rows = PhotoStorageService::expand('recipes', $this->db->fetchAll(
			'SELECT legacy_id, title, views, status, has_photo, recipe_id, x.reason, x.duplicate_of_recipe_id,
				(SELECT r.image_path FROM recipes r WHERE r.id = i.recipe_id) AS image_path
			 FROM recipe_imports i LEFT JOIN recipe_import_rejections x USING (legacy_id)' . $where
			. ' ORDER BY views DESC, legacy_id DESC LIMIT ? OFFSET ?',
			...[...$params, $limit, ($page - 1) * $limit],
		));
		return [$rows, $total];
	}
}
