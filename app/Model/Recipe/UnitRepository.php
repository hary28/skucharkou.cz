<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;
use Nette\Database\Row;


final class UnitRepository
{
	public function __construct(private readonly Connection $database)
	{
	}


	/** @return list<Row> */
	public function list(): array
	{
		return $this->database->fetchAll('SELECT code, label, grams_per_unit, is_active FROM units ORDER BY sort_order, label, code');
	}


	public function find(string $code): ?Row
	{
		return $this->database->fetch('SELECT * FROM units WHERE code = ?', $code);
	}

	public function isUsedInRecipes(string $code): bool
	{
		return $this->database->fetchField('SELECT 1 FROM recipe_ingredients WHERE unit = ? LIMIT 1', $code) !== null;
	}


	public function delete(string $code): bool
	{
		return $this->database->query('DELETE FROM units WHERE code = ?', $code)->getRowCount() === 1;
	}


	public function save(?string $code, array $fields): void
	{
		if ($code !== null) {
			$this->database->query('UPDATE units SET ? WHERE code = ?', $fields, $code);
			return;
		}
		$this->database->transaction(function () use ($fields): void {
			$units = $this->lockOrder();
			$last = end($units);
			$position = $last ? (int) $last->sort_order + 1 : 1;
			if ($position > 65535) {
				if (count($units) >= 65535) {
					throw new \DomainException('Číselník už obsahuje maximální počet jednotek.');
				}
				$this->writeOrder(array_column($units, 'code'), array_column($units, 'sort_order', 'code'));
				$position = count($units) + 1;
			}
			$this->database->query('INSERT INTO units', ['sort_order' => $position] + $fields);
		});
	}


	/** @param list<string> $codes */
	public function reorder(array $codes): bool
	{
		return $this->database->transaction(function () use ($codes): bool {
			$units = $this->lockOrder();
			$expected = array_column($units, 'code');
			$submitted = $codes;
			sort($expected, SORT_STRING);
			sort($submitted, SORT_STRING);
			if ($submitted !== $expected) {
				return false;
			}

			$this->writeOrder($codes, array_column($units, 'sort_order', 'code'));
			return true;
		});
	}


	/** @return list<Row> */
	private function lockOrder(): array
	{
		return $this->database->fetchAll('SELECT code, sort_order FROM units ORDER BY sort_order, label, code FOR UPDATE');
	}


	private function writeOrder(array $codes, array $previous): void
	{
		foreach ($codes as $index => $code) {
			$position = $index + 1;
			if ((int) $previous[$code] !== $position) {
				$this->database->query('UPDATE units SET sort_order = ? WHERE code = ?', $position, $code);
			}
		}
	}
}
