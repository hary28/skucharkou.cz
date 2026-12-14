<?php declare(strict_types=1);

namespace App\Presentation\Frontend\Article;

use App\Model\Recipe\ArticleRepository;
use App\Model\Recipe\RecipeText;
use App\Presentation\SessionPresenter;
use Nette\Utils\Paginator;


final class ArticlePresenter extends SessionPresenter
{
	public function __construct(private readonly ArticleRepository $articles)
	{
	}


	public function renderDefault(int $page = 1, string $tag = ''): void
	{
		$tags = $this->articles->tags();
		if ($tag !== '' && !isset($tags[$tag])) {
			$this->error();
		}
		$this->template->tag = $tag;
		$this->template->tags = $tags;
		$paginator = (new Paginator)->setItemsPerPage(12)->setItemCount($this->articles->count($tag))->setPage($page);
		if ($page !== $paginator->getPage()) {
			$this->error();
		}
		$this->template->paginator = $paginator;
		$this->template->articles = $this->articles->page($paginator->getItemsPerPage(), $paginator->getOffset(), tag: $tag);
	}


	public function actionDetail(string $slug): void
	{
		$user = $this->getUser();
		$manager = $user->isLoggedIn() && $user->isAllowed('recipeManagement');
		$article = $this->articles->findBySlug($slug, includeDrafts: $manager) ?? $this->error();
		$id = (int) $article->id;
		$preview = !$article->visible;
		if ($preview) {
			$response = $this->getHttpResponse();
			$response->setHeader('Cache-Control', 'private, no-store');
			$response->setHeader('X-Robots-Tag', 'noindex, nofollow');
			$response->setHeader('Referrer-Policy', 'same-origin');
		}
		$canonical = ArticleRepository::slug($article->title, $article->slug);
		if ($slug !== $canonical) {
			$this->redirectUrl($this->link('detail', ['slug' => $canonical]), 301);
		}
		if (!$manager && $this->getHttpRequest()->isMethod('GET')) {
			$this->articles->recordView($id);
		}
		$this->template->tags = $this->articles->tags($id);
		$this->template->related = $this->articles->related($id);
		$this->template->preview = $preview;
		$this->template->article = $article;
		$this->template->perexHtml = RecipeText::sanitize($article->perex_html ?? '');
		$this->template->bodyHtml = $article->body_html !== null
			? RecipeText::sanitize($article->body_html, articleImages: true)
			: RecipeText::fromPlain($article->body);
		$text = RecipeText::toPlain($this->template->perexHtml . ' ' . $this->template->bodyHtml);
		$this->template->readingMinutes = max(1, (int) ceil(preg_match_all('~\S+~u', $text) / 200));
		$this->template->recipes = $this->articles->recommendations($id);
	}
}
