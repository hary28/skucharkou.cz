<?php declare(strict_types=1);

namespace App\Presentation\Frontend\Sitemap;

use App\Model\Recipe\PhotoStorageService;
use App\Model\Recipe\ArticleRepository;
use App\Model\Recipe\IngredientRepository;
use Nette\Application\IPresenter;
use Nette\Application\LinkGenerator;
use Nette\Application\Request;
use Nette\Application\Responses\CallbackResponse;
use Nette\Database\Connection;
use Nette\Http\IRequest;
use Nette\Http\IResponse;


final class SitemapPresenter implements IPresenter
{
	public function __construct(
		private readonly Connection $database,
		private readonly LinkGenerator $links,
	) {
	}


	public function run(Request $request): CallbackResponse
	{
		return new CallbackResponse(function (IRequest $request, IResponse $response): void {
			$response->setContentType('application/xml', 'UTF-8');
			$response->setHeader('Cache-Control', 'no-cache');
			echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
			echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">', "\n";
			$this->entry('Home:default');
			$this->entry('Catalog:all');
			$this->entry('Catalog:latest');
			$base = $this->links->link('//Frontend:Home:default');
			foreach ($this->database->query('SELECT a.id, a.title, a.slug, IF(a.image_path IS NULL, r.id, NULL) AS fallback_recipe_id, COALESCE(a.image_path, r.image_path) AS image_path
				FROM articles a LEFT JOIN recipes r ON r.id = a.recipe_id AND r.is_published = 1 WHERE ' . ArticleRepository::Visible . ' ORDER BY a.id') as $i => $article) {
				PhotoStorageService::expand('articles', $article);
				if ($i === 0) {
					$this->entry('Article:default');
				}
				$this->entry('Article:detail', ['slug' => ArticleRepository::slug($article->title, $article->slug)],
					$article->image_path ? [$base . $article->image_path] : []);
			}
			if ($this->database->fetchField('SELECT 1 FROM ingredients WHERE is_approved = 1 LIMIT 1')) {
				$this->entry('Catalog:ingredients');
			}
			foreach ($this->database->query(
				'SELECT DISTINCT c.slug FROM categories c JOIN recipe_categories rc ON rc.category_id = c.id
				 JOIN recipes r ON r.id = rc.recipe_id WHERE r.is_published = 1 ORDER BY c.slug',
			) as $row) {
				$this->entry('Catalog:category', ['slug' => $row->slug]);
			}
			foreach ($this->database->query(
				'SELECT DISTINCT ri.ingredient_id, i.name FROM recipe_ingredients ri JOIN recipes r ON r.id = ri.recipe_id
				 JOIN ingredients i ON i.id = ri.ingredient_id AND i.is_approved = 1
				 WHERE r.is_published = 1 ORDER BY ri.ingredient_id',
			) as $row) {
				$this->entry('Catalog:ingredient', ['id' => $row->ingredient_id, 'slug' => IngredientRepository::slug($row->name)]);
			}
			$this->recipes();
			echo '</urlset>';
		});
	}


	private function recipes(): void
	{
		$base = $this->links->link('//Frontend:Home:default');
		$slug = null;
		$images = [];
		foreach ($this->database->query(
			'SELECT r.id, r.slug, r.image_path AS cover, p.image_path AS photo
			 FROM recipes r LEFT JOIN recipe_photos p ON p.recipe_id = r.id
			 WHERE r.is_published = 1 ORDER BY r.id, p.position, p.id',
		) as $row) {
			if ($slug !== null && $slug !== $row->slug) {
				$this->entry('Recipe:detail', ['slug' => $slug], $images);
				$images = [];
			}
			$slug = $row->slug;
			foreach ([$row->cover, $row->photo] as $path) {
				if ($path && count($images) < 1000) {
					$images[$path] = $base . PhotoStorageService::path('recipes', (int) $row->id, $path);
				}
			}
		}
		if ($slug !== null) {
			$this->entry('Recipe:detail', ['slug' => $slug], $images);
		}
	}


	private function entry(string $destination, array $parameters = [], array $images = []): void
	{
		$url = $this->links->link('//Frontend:' . $destination, $parameters);
		echo "\t<url>\n\t\t<loc>", htmlspecialchars($url, ENT_XML1, 'UTF-8'), "</loc>\n";
		foreach ($images as $image) {
			echo "\t\t<image:image><image:loc>", htmlspecialchars($image, ENT_XML1, 'UTF-8'), "</image:loc></image:image>\n";
		}
		echo "\t</url>\n";
	}
}
