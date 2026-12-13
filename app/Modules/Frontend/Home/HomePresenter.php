<?php declare(strict_types=1);

namespace App\Presentation\Frontend\Home;

use App\Core\ImageGenerator;
use App\Model\Recipe\PantryService;
use App\Model\Recipe\RecipeGuideService;
use App\Model\Recipe\RecipeRepository;
use App\Model\Recipe\RecipeSearchService;
use App\Presentation\SessionPresenter;
use Nette\Database\Row;
use Nette\Utils\Strings;


final class HomePresenter extends SessionPresenter
{
	public function __construct(
		private readonly RecipeRepository $recipes,
		private readonly RecipeSearchService $search,
		private readonly RecipeGuideService $guide,
		private readonly PantryService $pantry,
	) {
	}


	protected function startup(): void
	{
		parent::startup();
		$this->getHttpResponse()->setExpiration(null);
	}


	public function renderDefault(): void
	{
		$this->template->guideSteps = $this->guide->questions();
		$this->template->ingredientCategories = [];
		foreach ($this->template->categoryGroups as $group) {
			if ($group[0]->section_code === 'ingredient') {
				$this->template->ingredientCategories = $group;
				break;
			}
		}

		$this->template->sections = $this->recipes->homeSelections();
	}


	public function actionPantryOptions(string $q = '', int $page = 1): void
	{
		$rows = $this->pantry->options($this->normalizeQuery($q), (max(1, min(10000, $page)) - 1) * 12);
		$this->sendJson([
			'options' => array_map(static fn(Row $item): array => [
				'name' => $item->name,
				'photo' => ImageGenerator::getUrlThumb($item->photo, true, 100, 100),
				'matches' => (int) $item->matches,
			], array_slice($rows, 0, 12)),
			'hasMore' => count($rows) > 12,
		]);
	}


	public function actionGuide(int $step = 0, int $category = 0, int $minutes = 0): void
	{
		if ($category < 0 || !in_array($minutes, [0, ...RecipeGuideService::Times], true)) {
			$this->error('Neplatný výběr.', 400);
		}

		$options = match ($step) {
			0 => array_map(static fn(Row $item): array => [
				'id' => $item->id,
				'name' => $item->name,
				'matches' => $item->matches,
				'icon' => $item->icon,
				'photo' => $item->icon === null ? ImageGenerator::getUrlThumb($item->image_path, true, 100, 100) : null,
			], $this->guide->categories()),
			1 => $this->guide->times($category),
			2 => array_map(static fn(Row $item): array => [
				'id' => $item->id,
				'name' => $item->name,
				'matches' => $item->matches,
				'photo' => ImageGenerator::getUrlThumb($item->image_path, true, 100, 100),
			], $this->guide->ingredients($category, $minutes)),
			default => $this->error('Neplatný krok.', 400),
		};
		$this->sendJson(['options' => $options]);
	}


	public function actionSuggestions(string $q = ''): void
	{
		$query = $this->normalizeQuery($q);
		$ingredients = [];
		$recipes = [];
		if (Strings::length($query) >= 2) {
			$ingredients = array_map(fn(Row $item): array => [
				'title' => $item->title,
				'url' => $this->link(':Frontend:Catalog:search', ['ingredient' => $item->title]),
				'photo' => ImageGenerator::getUrlThumb($item->photo, true, 100, 100),
			], $this->search->ingredients($query));
			$recipes = array_map(fn(Row $recipe): array => [
				'title' => $recipe->title,
				'photo' => ImageGenerator::getUrlThumb($recipe->image_path, true, 100, 100),
				'url' => $this->link(':Frontend:Recipe:detail', ['slug' => $recipe->slug]),
			], $this->search->find($query, '', 5));
		}
		$this->sendJson(['ingredients' => $ingredients, 'recipes' => $recipes]);
	}


	public function actionRecipeCards(string $slugs = '', bool $nested = false): void
	{
		$slugs = array_values(array_filter(
			explode(',', substr($slugs, 0, 9000), 51),
			static fn(string $slug): bool => preg_match('~^[a-z0-9-]{1,160}$~D', $slug) === 1,
		));
		$this->sendJson(array_map(
			fn(Row $recipe) => $this->cardPayload($recipe, $nested),
			$this->recipes->publishedBySlugs(array_slice($slugs, 0, 50)),
		));
	}


	public function actionRandomRecipe(): void
	{
		$slug = $this->recipes->randomPublishedSlug();
		if ($slug === null) {
			$this->redirect(':Frontend:Catalog:all');
		}
		$this->redirect(':Frontend:Recipe:detail', ['slug' => $slug]);
	}


	private function normalizeQuery(string $query): string
	{
		return Strings::truncate(Strings::trim($query), 120, '');
	}


	private function cardPayload(Row $recipe, bool $nested): array
	{
		return [
			'slug' => $recipe->slug,
			'html' => $this->template->renderToString(__DIR__ . '/../_Components/recipeCard.latte', compact('recipe', 'nested')),
		];
	}
}
