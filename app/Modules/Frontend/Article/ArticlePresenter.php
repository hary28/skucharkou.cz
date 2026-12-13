<?php declare(strict_types=1);

namespace App\Presentation\Frontend\Article;

use App\Model\Recipe\ArticleRepository;
use App\Presentation\SessionPresenter;
use Nette\Utils\Paginator;


final class ArticlePresenter extends SessionPresenter
{
	public function __construct(private readonly ArticleRepository $articles)
	{
	}


	public function renderDefault(int $page = 1): void
	{
		$paginator = (new Paginator)->setItemsPerPage(12)->setItemCount($this->articles->count())->setPage($page);
		if ($page !== $paginator->getPage()) {
			$this->error();
		}
		$this->template->paginator = $paginator;
		$this->template->articles = $this->articles->page($paginator->getItemsPerPage(), $paginator->getOffset());
	}


	public function actionDetail(int $id, string $slug): void
	{
		$article = $this->articles->find($id) ?? $this->error();
		$canonical = ArticleRepository::slug($article->title);
		if ($slug !== $canonical) {
			$this->redirectUrl($this->link('detail', ['slug' => $canonical, 'id' => $id]), 301);
		}
		$this->template->article = $article;
	}
}
