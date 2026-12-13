<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;
use Nette\Database\Row;
use Nette\Utils\Strings;


final class ArticleRepository
{
	private const Published = 'FROM articles a LEFT JOIN recipes r ON r.id = a.recipe_id AND r.is_published = 1
		WHERE a.is_published = 1';


	public function __construct(private readonly Connection $database)
	{
	}


	public static function slug(string $title): string
	{
		return Strings::webalize($title) ?: 'clanek';
	}


	public function count(): int
	{
		return (int) $this->database->fetchField('SELECT COUNT(*) FROM articles WHERE is_published = 1');
	}


	public function page(int $limit, int $offset): array
	{
		return $this->database->fetchAll('SELECT a.id, a.title, r.image_path ' . self::Published
			. ' ORDER BY a.id DESC LIMIT ? OFFSET ?', $limit, $offset);
	}


	public function find(int $id): ?Row
	{
		return $this->database->fetch('SELECT a.id, a.title, a.body, r.image_path, r.slug AS recipe_slug '
			. self::Published . ' AND a.id = ?', $id);
	}
}
