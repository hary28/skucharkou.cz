<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;
use Nette\Database\Row;
use Nette\Http\FileUpload;
use Nette\Utils\Strings;


final class ArticleManagementService
{
	private const Summary = 'a.id, a.title, a.slug, a.publish_at, a.view_count, (' . ArticleRepository::Visible . ') AS visible, a.image_path, a.image_alt, a.is_published, a.recipe_id, r.slug AS recipe_slug, r.is_published AS recipe_published';
	private const From = ' FROM articles a LEFT JOIN recipes r ON r.id = a.recipe_id';


	public function __construct(
		private readonly Connection $db,
		private readonly ArticleRepository $articles,
		private readonly PhotoStorageService $photos,
	) {
	}


	public function search(string $query, ?bool $published, int $limit, int $after, string $tag = ''): array
	{
		$where = ['a.id > ?'];
		$params = [$after];
		if ($published !== null) {
			$where[] = 'a.is_published = ?';
			$params[] = (int) $published;
		}
		if ($tag !== '') {
			$where[] = 'EXISTS (SELECT 1 FROM article_tags t WHERE t.article_id = a.id AND t.slug = ?)';
			$params[] = Strings::webalize($tag);
		}
		foreach (array_unique(preg_split('~\s+~u', $query, -1, PREG_SPLIT_NO_EMPTY)) as $term) {
			$where[] = '(LOCATE(?, a.title) > 0 OR LOCATE(?, a.body) > 0 OR LOCATE(?, a.slug) > 0 OR LOCATE(?, a.perex_html) > 0
				OR LOCATE(?, r.slug) > 0)';
			array_push($params, $term, $term, $term, $term, $term);
		}
		$params[] = $limit + 1;
		$items = PhotoStorageService::expand('articles', $this->db->fetchAll(
			'SELECT ' . self::Summary . self::From . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY a.id LIMIT ?',
			...$params,
		));
		$more = count($items) > $limit;
		if ($more) {
			array_pop($items);
		}
		return ['items' => array_map(self::summary(...), $items), 'nextAfter' => $more ? (int) end($items)->id : null];
	}


	private static function summary(Row $row): array
	{
		return [
			'id' => (int) $row->id,
			'title' => $row->title,
			'slug' => ArticleRepository::slug($row->title, $row->slug),
			'image_path' => $row->image_path,
			'image_alt' => $row->image_alt ?? '',
			'published' => (bool) $row->is_published,
			'status' => $row->visible ? 'published' : ($row->is_published ? 'scheduled' : 'draft'),
			'publish_at' => $row->publish_at === null ? null : ArticleRepository::localDate((int) $row->publish_at)->format('Y-m-d\TH:i'),
			'views' => (int) $row->view_count,
			'path' => $row->visible ? '/clanek/' . ArticleRepository::slug($row->title, $row->slug) : null,
			'recipe_id' => $row->recipe_id === null ? null : (int) $row->recipe_id,
			'recipe_slug' => $row->recipe_slug,
			'recipe_published' => $row->recipe_id === null ? null : (bool) $row->recipe_published,
		];
	}


	public function detail(int $id): array
	{
		$row = PhotoStorageService::expand('articles', $this->db->fetch('SELECT ' . self::Summary . ', a.seo_title, a.meta_description, a.author_name, a.author_bio, a.author_url, a.share_path, a.share_alt, a.modified_at, a.body, a.body_html, a.perex_html, '
			. ArticleRepository::Recent . self::From . ' WHERE a.id = ?', ArticleRepository::periodStart(), $id))
			?? throw new \DomainException('Článek neexistuje.');
		$recipes = $this->articles->recommendations($id, includeDrafts: true);
		return self::summary($row) + [
			'seo_title' => $row->seo_title ?? '',
			'meta_description' => $row->meta_description ?? '',
			'author_name' => $row->author_name ?? '',
			'author_bio' => $row->author_bio ?? '',
			'author_url' => $row->author_url ?? '',
			'share_path' => $row->share_path ?? '',
			'share_alt' => $row->share_alt ?? '',
			'modified_at' => $row->modified_at ? ArticleRepository::localDate($row->modified_at)->format(DATE_ATOM) : null,
			'views_30_days' => (int) $row->recent_views,
			'tags' => array_values($this->articles->tags($id)),
			'related_ids' => array_column($this->articles->related($id, includeDrafts: true), 'id'),
			'body' => $row->body,
			'body_html' => $row->body_html ?? RecipeText::fromPlain($row->body),
			'perex_html' => $row->perex_html ?? '',
			'recipe_ids' => array_column($recipes, 'id'),
			'recommendations' => array_map(static fn(Row $recipe) => [
				'id' => (int) $recipe->id, 'title' => $recipe->title,
				'slug' => $recipe->slug, 'published' => (bool) $recipe->is_published,
			], $recipes),
		];
	}


	private function content(array $fields, bool $creating, array &$pending): array
	{
		$data = [];
		foreach (['seo_title' => 200, 'meta_description' => 320, 'author_name' => 120, 'author_bio' => 1000, 'author_url' => 500, 'share_alt' => 255] as $key => $limit) {
			if (!array_key_exists($key, $fields)) {
				continue;
			}
			if (!is_string($fields[$key]) || Strings::length($fields[$key]) > $limit) {
				throw new \InvalidArgumentException("Pole $key musí být text do $limit znaků.");
			}
			$data[$key] = Strings::trim($fields[$key]);
		}
		if (!empty($data['author_url']) && (!filter_var($data['author_url'], FILTER_VALIDATE_URL) || !str_starts_with($data['author_url'], 'https://'))) {
			throw new \InvalidArgumentException('Zadejte platnou adresu profilu začínající https://.');
		}
		if ($creating || array_key_exists('title', $fields)) {
			$title = $fields['title'] ?? null;
			if (!is_string($title) || Strings::trim($title) === '' || Strings::length($title) > 200) {
				throw new \InvalidArgumentException('Zadejte nadpis do 200 znaků.');
			}
			$data['title'] = Strings::trim($title);
		}
		if (array_key_exists('slug', $fields)) {
			$slug = $fields['slug'];
			if (!is_string($slug) || strlen($slug) > 160 || ($slug !== '' && !preg_match('~^[a-z0-9]+(?:-[a-z0-9]+)*$~D', $slug))) {
				throw new \InvalidArgumentException('V adrese použijte malá písmena bez diakritiky, číslice a pomlčky (nejvýše 160 znaků).');
			}
			$data['slug'] = $slug === '' ? null : $slug;
		}
		if (array_key_exists('image_alt', $fields)) {
			if (!is_string($fields['image_alt']) || Strings::length($fields['image_alt']) > 255) {
				throw new \InvalidArgumentException('Popis obrázku může mít nejvýše 255 znaků.');
			}
			$data['image_alt'] = Strings::trim($fields['image_alt']);
		}
		if (array_key_exists('body_html', $fields) && array_key_exists('body', $fields)) {
			throw new \InvalidArgumentException('Pošlete buď body_html, nebo body.');
		}
		foreach (['perex_html' => 32000, 'body_html' => 240000] as $key => $maxBytes) {
			if (!array_key_exists($key, $fields)) {
				continue;
			}
			if (!is_string($fields[$key]) || ($key === 'perex_html' && strlen($fields[$key]) > $maxBytes)) {
				throw new \InvalidArgumentException("Pole $key musí být text do $maxBytes bajtů.");
			}
			$html = $key === 'body_html' ? ArticleImages::prepare($fields[$key], $pending) : RecipeText::sanitize($fields[$key]);
			if (strlen($html) > $maxBytes) {
				throw new \InvalidArgumentException('Formátovaný text je příliš dlouhý.');
			}
			$data[$key] = $html;
		}
		if ($creating || isset($data['body_html']) || array_key_exists('body', $fields)) {
			$body = isset($data['body_html']) ? RecipeText::toPlain($data['body_html']) : ($fields['body'] ?? null);
			if (!is_string($body) || Strings::trim($body) === '' || Strings::length($body) > 100000) {
				throw new \InvalidArgumentException('Zadejte text článku do 100 000 znaků.');
			}
			$data['body'] = Strings::trim($body);
			$data['body_html'] ??= null;
		}
		foreach (['published', 'remove_photo', 'remove_share_photo'] as $key) {
			if (array_key_exists($key, $fields) && !is_bool($fields[$key])) {
				throw new \InvalidArgumentException("Neplatný parametr $key.");
			}
		}
		if (array_key_exists('publish_at', $fields)) {
			$value = $fields['publish_at'];
			$data['publish_at'] = null;
			if ($value !== null) {
				if (!is_string($value) || !preg_match('~^[1-9]\d{3}-\d{2}-\d{2}T\d{2}:\d{2}$~D', $value)) {
					throw new \InvalidArgumentException('Použijte datum a čas ve formátu RRRR-MM-DDTHH:MM.');
				}
				$date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new \DateTimeZone('Europe/Prague'));
				if (!$date || $date->format('Y-m-d\TH:i') !== $value || $date->getTimestamp() < 0) {
					throw new \InvalidArgumentException('Neplatné datum nebo čas vydání.');
				}
				$data['publish_at'] = $date->getTimestamp();
			}
		}
		if (isset($fields['published'])) {
			$data['is_published'] = (int) $fields['published'];
		}
		if ($fields['remove_photo'] ?? false) {
			$data['image_path'] = null;
		}
		if ($fields['remove_share_photo'] ?? false) {
			$data['share_path'] = null;
		}
		return $data;
	}


	private function recipeIds(array $fields): ?array
	{
		$keys = array_intersect(['recipe_ids', 'recipe_id', 'recipe_slug'], array_keys($fields));
		if (!$keys) {
			return null;
		}
		if (count($keys) > 1) {
			throw new \InvalidArgumentException('Pro recepty použijte pouze jedno z polí recipe_ids, recipe_id a recipe_slug.');
		}
		if (isset($fields['recipe_slug'])) {
			$slug = $fields['recipe_slug'];
			if (!is_string($slug) || Strings::trim($slug) === '' || Strings::length($slug) > 160) {
				throw new \InvalidArgumentException('Neplatná adresa receptu.');
			}
			$fields['recipe_id'] = $this->db->fetchField('SELECT id FROM recipes WHERE slug = ? LOCK IN SHARE MODE', $slug)
				?? throw new \DomainException('Propojený recept neexistuje.');
		}
		$ids = array_key_exists('recipe_ids', $fields) ? $fields['recipe_ids'] : (isset($fields['recipe_id']) ? [$fields['recipe_id']] : []);
		if (!is_array($ids) || !array_is_list($ids) || count($ids) > 50) {
			throw new \InvalidArgumentException('Vyberte nejvýše 50 doporučených receptů.');
		}
		foreach ($ids as $id) {
			if (!is_int($id) || $id < 1 || $id > 4294967295) {
				throw new \InvalidArgumentException('Neplatné ID receptu.');
			}
		}
		if ($ids && count($this->db->fetchAll('SELECT id FROM recipes WHERE id IN (?) LOCK IN SHARE MODE', $ids)) !== count($ids)) {
			throw new \DomainException('Některý recept neexistuje nebo je vybraný vícekrát.');
		}
		return $ids;
	}


	private function saveLinks(int $id, array $fields): void
	{
		if (array_key_exists('tags', $fields)) {
			$tags = $fields['tags'];
			if (!is_array($tags) || !array_is_list($tags) || count($tags) > 20) {
				throw new \InvalidArgumentException('Zadejte nejvýše 20 štítků.');
			}
			$labels = [];
			foreach ($tags as $tag) {
				if (!is_string($tag) || Strings::length($tag) > 60 || str_contains($tag, ',')
					|| ($slug = Strings::webalize($tag)) === '' || strlen($slug) > 100) {
					throw new \InvalidArgumentException('Štítek musí obsahovat písmena nebo čísla a mít nejvýše 60 znaků.');
				}
				$labels[$slug] = Strings::trim($tag);
			}
			$this->db->query('DELETE FROM article_tags WHERE article_id = ?', $id);
			$position = 0;
			foreach ($labels as $slug => $label) {
				$this->db->query('INSERT INTO article_tags', ['article_id' => $id, 'slug' => $slug, 'label' => $label, 'position' => $position++]);
			}
		}
		if (array_key_exists('related_ids', $fields)) {
			$ids = $fields['related_ids'];
			if (!is_array($ids) || !array_is_list($ids) || count($ids) > 12) {
				throw new \InvalidArgumentException('Vyberte nejvýše 12 souvisejících článků.');
			}
			foreach ($ids as $target) {
				if (!is_int($target) || $target < 1 || $target > 4294967295 || $target === $id) {
					throw new \InvalidArgumentException('Vyberte platné ID jiného článku.');
				}
			}
			if ($ids && count($this->db->fetchAll('SELECT id FROM articles WHERE id IN (?) LOCK IN SHARE MODE', $ids)) !== count($ids)) {
				throw new \DomainException('Některý článek neexistuje nebo je vybraný vícekrát.');
			}
			$this->db->query('DELETE FROM article_related WHERE article_id = ?', $id);
			foreach ($ids as $position => $target) {
				$this->db->query('INSERT INTO article_related', ['article_id' => $id, 'related_id' => $target, 'position' => $position]);
			}
		}
	}


	public function save(?int $id, array $fields, ?FileUpload $photo = null, ?FileUpload $share = null): array
	{
		$pending = [];
		$data = $this->content($fields, $id === null, $pending);
		foreach (['remove_photo' => $photo, 'remove_share_photo' => $share] as $remove => $file) {
			if ($file && (($fields[$remove] ?? false) || !$file->isOk() || $file->getSize() > 5 * 1024 * 1024
				|| !in_array($file->getContentType(), ['image/jpeg', 'image/png', 'image/webp'], true))) {
				throw new \InvalidArgumentException('Vyberte JPG, PNG nebo WebP do 5 MB. Při nahrání nezadávejte odstranění obrázku.');
			}
		}

		$newPath = $oldPath = null;
		$created = $removed = [];
		try {
			$result = $this->db->transaction(function () use ($id, $data, $fields, $photo, $share, $pending, &$created, &$removed, &$newPath, &$oldPath): array {
				$ids = $this->recipeIds($fields);
				if ($ids !== null) {
					$data['recipe_id'] = $ids[0] ?? null;
				}
				if (!$data && !$photo && !$share && !array_key_exists('tags', $fields) && !array_key_exists('related_ids', $fields)) {
					throw new \InvalidArgumentException('Zadejte alespoň jedno pole k úpravě.');
				}
				$row = null;
				if ($id !== null) {
					$row = PhotoStorageService::expand('articles', $this->db->fetch('SELECT * FROM articles WHERE id = ? FOR UPDATE', $id))
						?? throw new \DomainException('Článek neexistuje.');
					if ($photo || array_key_exists('image_path', $data)) {
						$oldPath = $row->image_path;
					}
				}
				$profile = array_replace((array) $row, $data);
				if (empty($profile['author_name']) && (!empty($profile['author_url']) || !empty($profile['author_bio']))) {
					throw new \InvalidArgumentException('K profilu doplňte jméno autora.');
				}
				$enabled = $data['is_published'] ?? $row?->is_published;
				$publishAt = array_key_exists('publish_at', $data) ? $data['publish_at'] : $row?->publish_at;
				if ($enabled && $publishAt === null && (!$row?->is_published || $row->publish_at !== null)) {
					$data['publish_at'] = time();
				}
				if ($id === null) {
					$this->db->query('INSERT INTO articles', ['title' => $data['title'], 'body' => $data['body'], 'is_published' => 0]);
					$id = (int) $this->db->getInsertId();
				}
				if (!$row || array_key_exists('slug', $data) || !$row->slug) {
					$data['slug'] = $this->reserveSlug($id, $profile['title'], $data['slug'] ?? null);
				}
				if (array_key_exists('body_html', $data)) {
					$existing = ArticleImages::paths($row->body_html ?? '', $id);
					if ($data['body_html'] !== null) {
						$data['body_html'] = ArticleImages::store($data['body_html'], $id, $pending, $existing, $this->photos, $created);
						if (strlen($data['body_html']) > 240000) {
							throw new \InvalidArgumentException('Formátovaný text s obrázky je příliš dlouhý.');
						}
					}
					$removed = array_diff($existing, ArticleImages::paths($data['body_html'] ?? '', $id));
				}
				if ($share || array_key_exists('share_path', $data)) {
					if ($row?->share_path) {
						$removed[] = $row->share_path;
					}
					if ($share) {
						$created[] = $sharePath = $this->photos->store($share, 'articles', $id, social: true);
						$data['share_path'] = PhotoStorageService::filename('articles', $id, $sharePath);
					}
				}
				if ($row) {
					$changed = $photo !== null;
					foreach (['title', 'body_html', 'perex_html', 'image_path', 'image_alt', 'author_name', 'author_bio', 'author_url'] as $key) {
						if (array_key_exists($key, $data)) {
							$before = $key === 'body_html' ? ($row->body_html ?? RecipeText::fromPlain($row->body)) : $row->$key;
							$after = $key === 'body_html' ? ($data['body_html'] ?? RecipeText::fromPlain($data['body'])) : $data[$key];
							$changed = $changed || (string) $before !== (string) $after;
						}
					}
					if ($changed) {
						$data['modified_at'] = time();
					}
				}
				if ($data) {
					$this->db->query('UPDATE articles SET ? WHERE id = ?', $data, $id);
				}
				$this->saveLinks($id, $fields);
				if ($photo) {
					try {
						$newPath = $this->photos->store($photo, 'articles', $id);
					} catch (\InvalidArgumentException | \Nette\Utils\ImageException $error) {
						throw new \InvalidArgumentException('Použijte platný obrázek do 16 megapixelů.', previous: $error);
					}
					$this->db->query('UPDATE articles SET image_path = ? WHERE id = ?', PhotoStorageService::filename('articles', $id, $newPath), $id);
				}
				if ($ids !== null) {
					$this->db->query('DELETE FROM article_recipes WHERE article_id = ?', $id);
					if ($ids) {
						$links = [];
						foreach ($ids as $position => $recipeId) {
							$links[] = ['article_id' => $id, 'recipe_id' => $recipeId, 'position' => $position];
						}
						$this->db->query('INSERT INTO article_recipes', $links);
					}
				}
				return $this->detail($id);
			});
		} catch (\Throwable $error) {
			foreach ($created as $path) {
				$this->photos->remove($path);
			}
			$this->photos->remove($newPath);
			throw $error;
		}
		foreach ($removed as $path) {
			$this->photos->remove($path);
		}
		$this->photos->remove($oldPath);
		return $result;
	}


	/** Reserve current and past paths in the same transaction as the article. */
	private function reserveSlug(int $id, string $title, ?string $requested): string
	{
		$base = ArticleRepository::slug($title, $requested);
		for ($number = 1; ; $number++) {
			$suffix = $number === 1 ? '' : '-' . $number;
			$slug = rtrim(substr($base, 0, 160 - strlen($suffix)), '-') . $suffix;
			if ($this->db->query('INSERT IGNORE INTO article_paths (slug, article_id) VALUES (?, ?)', $slug, $id)->getRowCount()) {
				return $slug;
			}
			$owner = $this->db->fetchField('SELECT article_id FROM article_paths WHERE slug = ? FOR UPDATE', $slug);
			if ((int) $owner === $id) {
				return $slug;
			}
			if ($requested !== null || !$owner) {
				throw new \InvalidArgumentException('Tuto adresu už používá jiný článek. Zvolte jinou nebo pole vymažte pro automatické vytvoření.');
			}
		}
	}


	public function delete(int $id, bool $dryRun): array
	{
		$inline = [];
		$result = $this->db->transaction(function () use ($id, $dryRun, &$inline): array {
			$row = PhotoStorageService::expand('articles', $this->db->fetch('SELECT ' . self::Summary . ', a.body_html, a.share_path' . self::From . ' WHERE a.id = ? FOR UPDATE', $id))
				?? throw new \DomainException('Článek neexistuje.');
			if (!$dryRun) {
				$inline = ArticleImages::paths($row->body_html ?? '', $id);
				$inline[] = $row->share_path;
				$this->db->query('DELETE FROM articles WHERE id = ?', $id);
			}
			return ['dry_run' => $dryRun, 'deleted' => !$dryRun, 'article' => self::summary($row)];
		});
		if (!$dryRun) {
			foreach ($inline as $path) {
				$this->photos->remove($path);
			}
			$this->photos->remove($result['article']['image_path']);
		}
		return $result;
	}
}
