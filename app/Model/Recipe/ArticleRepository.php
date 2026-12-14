<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;
use Nette\Database\Row;
use Nette\Utils\Strings;


final class ArticleRepository
{
	public const Visible = 'a.is_published = 1 AND (a.publish_at IS NULL OR a.publish_at <= UNIX_TIMESTAMP())';
	private const Summary = 'a.id, a.title, a.slug, a.perex_html, a.is_published, a.publish_at, a.view_count,
		(' . self::Visible . ') AS visible, IF(a.image_path IS NULL, r.id, NULL) AS fallback_recipe_id, COALESCE(a.image_path, r.image_path) AS image_path,
		IF(a.image_path IS NULL, NULL, a.image_alt) AS image_alt';
	private const From = ' FROM articles a LEFT JOIN recipes r ON r.id = a.recipe_id AND r.is_published = 1';
	public const Recent = 'COALESCE((SELECT SUM(v.views) FROM article_daily_views v WHERE v.article_id = a.id AND v.view_day >= ?), 0) AS recent_views';


	public function __construct(private readonly Connection $database)
	{
	}


	public static function slug(string $title, ?string $slug = null): string
	{
		return $slug ?? (Strings::webalize($title) ?: 'clanek');
	}


	public static function localDate(int $timestamp): \DateTimeImmutable
	{
		return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone('Europe/Prague'));
	}


	public static function periodStart(): string
	{
		return self::localDate(time())->modify('-29 days')->format('Y-m-d');
	}


	public function count(string $tag = ''): int
	{
		return (int) $this->database->fetchField('SELECT COUNT(*) FROM articles a WHERE ' . self::Visible
			. ($tag === '' ? '' : ' AND EXISTS (SELECT 1 FROM article_tags t WHERE t.article_id = a.id AND t.slug = ?)'),
			...($tag === '' ? [] : [$tag]));
	}


	public function page(int $limit, int $offset, bool $includeDrafts = false, string $tag = '', string $sort = 'newest'): array
	{
		$select = self::Summary;
		$params = [];
		$order = 'a.publish_at DESC, a.id DESC';
		$where = ' WHERE ' . self::Visible;
		if ($includeDrafts) {
			$select .= ', ' . self::Recent;
			$params[] = self::periodStart();
			$where = '';
			$order = match ($sort) {
				'views' => 'a.view_count DESC, a.id DESC',
				'recent' => 'recent_views DESC, a.id DESC',
				default => 'a.id DESC',
			};
		} elseif ($tag !== '') {
			$where .= ' AND EXISTS (SELECT 1 FROM article_tags t WHERE t.article_id = a.id AND t.slug = ?)';
			$params[] = $tag;
		}
		array_push($params, $limit, $offset);
		return PhotoStorageService::expand('articles', $this->database->fetchAll('SELECT ' . $select . self::From . $where . " ORDER BY $order LIMIT ? OFFSET ?", ...$params));
	}


	public function findBySlug(string $slug, bool $includeDrafts = false): ?Row
	{
		$id = $this->database->fetchField('SELECT article_id FROM article_paths WHERE slug = ?', $slug);
		return $id === null ? null : $this->find((int) $id, $includeDrafts);
	}


	public function find(int $id, bool $includeDrafts = false): ?Row
	{
		return PhotoStorageService::expand('articles', $this->database->fetch('SELECT ' . self::Summary . ', a.seo_title, a.meta_description, a.author_name, a.author_bio, a.author_url, a.share_path, a.share_alt, a.modified_at, a.body, a.body_html, r.slug AS recipe_slug'
			. self::From . ' WHERE a.id = ?' . ($includeDrafts ? '' : ' AND ' . self::Visible), $id));
	}


	public function recordView(int $id): void
	{
		$this->database->transaction(function () use ($id): void {
			$changed = $this->database->query('UPDATE articles a SET view_count = view_count + 1 WHERE a.id = ? AND ' . self::Visible, $id);
			if ($changed->getRowCount()) {
				$this->database->query('INSERT INTO article_daily_views (article_id, view_day, views) VALUES (?, ?, 1)
					ON DUPLICATE KEY UPDATE views = views + 1', $id, self::localDate(time())->format('Y-m-d'));
			}
		});
	}


	public function tags(?int $id = null): array
	{
		if ($id !== null) {
			return $this->database->fetchPairs('SELECT slug, label FROM article_tags WHERE article_id = ? ORDER BY position', $id);
		}
		return $this->database->fetchPairs('SELECT t.slug, MIN(t.label) AS label FROM article_tags t
			JOIN articles a ON a.id = t.article_id WHERE ' . self::Visible . ' GROUP BY t.slug ORDER BY label');
	}


	public function related(int $id, bool $includeDrafts = false): array
	{
		$manual = PhotoStorageService::expand('articles', $this->database->fetchAll('SELECT ' . self::Summary . self::From
			. ' JOIN article_related x ON x.related_id = a.id WHERE x.article_id = ?'
			. ($includeDrafts ? '' : ' AND ' . self::Visible) . ' ORDER BY x.position', $id));
		if ($includeDrafts || $manual || $this->database->fetchField('SELECT 1 FROM article_related WHERE article_id = ? LIMIT 1', $id)) {
			return $manual;
		}
		$tags = array_keys($this->tags($id));
		if (!$tags) {
			return [];
		}
		return PhotoStorageService::expand('articles', $this->database->fetchAll('SELECT ' . self::Summary . self::From . '
			JOIN (SELECT article_id, COUNT(*) AS common_tags FROM article_tags
				WHERE slug IN (?) AND article_id <> ? GROUP BY article_id) shared ON shared.article_id = a.id
			WHERE ' . self::Visible . ' ORDER BY shared.common_tags DESC, a.publish_at DESC, a.id DESC LIMIT 3', $tags, $id));
	}


	public function recommendations(int $id, bool $includeDrafts = false): array
	{
		return PhotoStorageService::expand('recipes', $this->database->fetchAll(
			'SELECT r.id, r.title, r.slug, r.image_path, r.preparation_minutes, r.difficulty, r.is_published
			 FROM article_recipes ar JOIN recipes r ON r.id = ar.recipe_id WHERE ar.article_id = ?'
			. ($includeDrafts ? '' : ' AND r.is_published = 1') . ' ORDER BY ar.position', $id,
		));
	}
}
