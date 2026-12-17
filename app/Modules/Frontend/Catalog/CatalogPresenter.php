<?php declare(strict_types=1);

namespace App\Presentation\Frontend\Catalog;

use App\Model\Recipe\CategoryRepository;
use App\Model\Recipe\IngredientRepository;
use App\Model\Recipe\PantryService;
use App\Model\Recipe\RecipeGuideService;
use App\Model\Recipe\RecipeRepository;
use App\Model\Recipe\RecipeSearchService;
use App\Presentation\SessionPresenter;
use Nette\Utils\Paginator;
use Nette\Utils\Strings;


final class CatalogPresenter extends SessionPresenter
{
	public function __construct(
		private readonly CategoryRepository $categories,
		private readonly IngredientRepository $ingredients,
		private readonly RecipeRepository $recipes,
		private readonly RecipeSearchService $search,
		private readonly RecipeGuideService $guide,
		private readonly PantryService $pantry,
	) {
	}


	public function renderAll(int $page = 1): void
	{
		$this->prepareSearch('Všechny recepty', $page, '', '');
	}


	public function renderSearch(string $q = '', string $ingredient = '', int $page = 1): void
	{
		$ingredient = Strings::truncate(Strings::trim($ingredient), 200, '');
		$q = $ingredient === '' ? Strings::truncate(Strings::trim($q), 120, '') : '';
		if ($q === '' && $ingredient === '') {
			$this->redirect('all');
		}
		$this->template->searchValue = $ingredient !== '' ? $ingredient : $q;
		$heading = $ingredient !== '' ? "Recepty se surovinou: $ingredient" : "Výsledky hledání: $q";
		$this->prepareSearch($heading, $page, $q, $ingredient);
	}


	private function prepareSearch(string $heading, int $page, string $query, string $ingredient): void
	{
		$paginator = $this->paginate($page, $this->search->count($query, $ingredient));
		if ($page !== $paginator->getPage()) {
			$this->error();
		}
		$this->setView('listing');
		$this->template->heading = $heading;
		$this->template->byIngredient = false;
		$this->template->recipes = $this->search->find($query, $ingredient, $paginator->getItemsPerPage(), $paginator->getOffset());
	}


	public function renderPantry(array $include = [], array $exclude = [], int $page = 1): void
	{
		if ($page < 1 || $page > 10000) {
			$this->error();
		}
		$include = PantryService::ingredientFilters($include);
		$exclude = PantryService::ingredientFilters($exclude);
		$perPage = 21;
		[$rows, $missing] = $this->pantry->find($include, $exclude, $perPage + 1, ($page - 1) * $perPage);
		$this->setView('tips');
		$this->template->guideSteps = $this->guide->questions();
		$this->template->heading = 'Z vaší lednice';
		$this->template->include = $include;
		$this->template->exclude = $exclude;
		$this->template->missing = $include ? $missing : null;
		$this->template->recipes = array_slice($rows, 0, $perPage);
		$this->template->hasMore = count($rows) > $perPage && $page < 10000;
		$this->template->page = $page;
	}


	public function renderTips(
		int $category = 0,
		int $minutes = 0,
		int $food = 0,
		int $seed = 0,
		int $page = 1,
	): void {
		if ($page < 1 || $page > 10000 || !in_array($minutes, [0, ...RecipeGuideService::Times], true)) {
			$this->error();
		}
		$selection = [];
		if ($category) {
			$item = $this->categories->find($category) ?? $this->error();
			$selection[] = $item->name;
		}
		if ($minutes) {
			$selection[] = "Do $minutes minut";
		}
		if ($food) {
			$item = $this->ingredients->find($food) ?? $this->error();
			$selection[] = $item->name;
		}
		$rows = $this->guide->recommendations($category, $minutes, $food, $seed, 4, ($page - 1) * 3);
		$this->template->guideSteps = $this->guide->questions();
		$this->template->heading = 'Tipy pro vás';
		$this->template->selection = $selection ? implode(' · ', $selection) : 'Bez omezení';
		$this->template->recipes = array_slice($rows, 0, 3);
		$this->template->hasMore = count($rows) > 3 && $page < 10000;
		$this->template->page = $page;
	}


	public function renderInspiration(string $slug, int $page = 1): void
	{
		$heading = RecipeRepository::DailyInspiration[$slug] ?? RecipeRepository::QuickTips[$slug] ?? $this->error();
		$paginator = $this->paginate($page, $this->recipes->inspirationCount($slug));
		if ($page !== $paginator->getPage()) {
			$this->error();
		}
		$this->setView('listing');
		$this->template->heading = $heading;
		$this->template->byIngredient = false;
		$this->template->recipes = $this->recipes->inspirationPage($slug, $paginator->getItemsPerPage(), $paginator->getOffset());
	}


	public function renderLatest(int $page = 1): void
	{
		$paginator = $this->paginate($page, $this->recipes->latestCount(), 20);
		if ($page !== $paginator->getPage()) {
			$this->error();
		}
		$this->setView('listing');
		$this->template->heading = 'Nejnovější recepty';
		$this->template->byIngredient = false;
		$this->template->recipes = $this->recipes->latestPage($paginator->getLength(), $paginator->getOffset());
	}


	public function renderIngredients(int $page = 1): void
	{
		$paginator = $this->paginate($page, $this->ingredients->count(), 100);
		$this->template->ingredients = $this->ingredients->page($paginator->getItemsPerPage(), $paginator->getOffset());
	}


	public function renderCategory(string $slug, int $page = 1): void
	{
		$category = $this->categories->findBySlug($slug) ?? $this->error('Kategorie nebyla nalezena.');
		$this->template->category = $category;
		$this->template->subcategories = array_filter(
			$this->categories->list(publishedOnly: true),
			static fn($item) => $item->parent_id === $category->id,
		);
		$this->template->parentCategory = $category->parent_id
			? $this->categories->find((int) $category->parent_id)
			: null;
		$this->prepareListing($category->name, $page, (int) $category->id, null);
	}


	public function actionIngredient(int $id, int $page = 1, string $slug = ''): void
	{
		$item = $this->ingredients->find($id) ?? $this->ingredients->findMerged($id) ?? $this->error('Surovina nebyla nalezena.');
		$canonical = IngredientRepository::slug($item->name);
		if ($slug !== $canonical || $id !== (int) $item->id) {
			$this->redirectUrl($this->link('ingredient', [
				'id' => $item->id, 'slug' => $canonical, 'page' => max(1, $page),
			]), 301);
		}
		$this->template->ingredient = $item;
	}


	public function renderIngredient(int $id, int $page = 1, string $slug = ''): void
	{
		$this->prepareListing(Strings::firstUpper($this->template->ingredient->name), $page, null, $id);
	}


	private function prepareListing(string $heading, int $page, ?int $categoryId, ?int $ingredientId): void
	{
		$this->setView('listing');
		$this->template->heading = $heading;
		$this->template->byIngredient = $ingredientId !== null;
		$paginator = $this->paginate($page, $this->recipes->catalogCount($categoryId, $ingredientId));
		$this->template->recipes = $this->recipes->catalogPage(
			$categoryId, $ingredientId, $paginator->getItemsPerPage(), $paginator->getOffset(),
		);
	}


	private function paginate(int $page, int $total, int $perPage = 24): Paginator
	{
		return $this->template->paginator = (new Paginator)
			->setItemsPerPage($perPage)
			->setItemCount($total)
			->setPage(max(1, $page));
	}
}
