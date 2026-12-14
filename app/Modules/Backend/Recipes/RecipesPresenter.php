<?php declare(strict_types=1);

namespace App\Presentation\Backend\Recipes;

use App\Model\Recipe\CategoryRepository;
use App\Model\Recipe\RecipeRepository;
use App\Model\Recipe\RecipeDifficulty;
use App\Model\Recipe\RecipeIngredients;
use App\Model\Recipe\RecipeProcedure;
use App\Model\Recipe\RecipeText;
use App\Model\Recipe\IngredientRepository;
use App\Model\Recipe\PhotoStorageService;
use App\Model\Recipe\UnitRepository;
use App\Presentation\Backend\AdminForm;
use App\Presentation\Backend\BackendPresenter;
use Nette\Application\Attributes\Persistent;
use Nette\Application\UI\Form;
use Nette\Database\Row;
use Nette\Database\UniqueConstraintViolationException;
use Nette\Forms\Helpers;
use Nette\Utils\Strings;


final class RecipesPresenter extends BackendPresenter
{
	#[Persistent]
	public string $q = '';

	#[Persistent]
	public string $filter = 'total';

	#[Persistent]
	public string $sort = 'newest';

	private ?Row $recipe = null;
	private array $photos = [];
	private array $ingredientRows = [];
	private ?array $categoryOptions = null;
	private ?array $catalog = null;
	private ?array $units = null;


	public function __construct(
		private readonly RecipeRepository $recipes,
		private readonly CategoryRepository $categories,
		private readonly IngredientRepository $ingredients,
		private readonly PhotoStorageService $photoStorage,
		private readonly UnitRepository $unitRepository,
	) {
	}


	protected function requiredPermission(): string
	{
		return 'recipeManagement';
	}


	protected function supportsFormModal(): bool
	{
		return false;
	}


	public function renderDefault(int $page = 1): void
	{
		$this->q = Strings::truncate(Strings::trim($this->q), 120, '');
		$this->template->query = $this->q;
		$filters = [
			'total' => 'Všechny recepty',
			'drafts' => 'Koncepty',
			'pending' => 'Ke schválení',
			'revisions' => 'Revize ke schválení',
			'imports' => 'Importy ke schválení',
		];
		$sortOptions = [
			'newest' => 'Nejnovější',
			'views' => 'Nejvíce zobrazení',
			'views-asc' => 'Nejméně zobrazení',
			'favorites' => 'Nejoblíbenější',
			'favorites-asc' => 'Nejméně oblíbené',
		];
		if (!isset($filters[$this->filter], $sortOptions[$this->sort])) {
			$this->error();
		}
		$counts = $this->recipes->reviewCounts($this->q);
		$this->template->filters = $filters;
		$this->template->filter = $this->filter;
		$this->template->sortOptions = $sortOptions;
		$this->template->sort = $this->sort;
		$this->template->counts = $counts;
		$paginator = $this->paginate($page, (int) $counts[$this->filter], 50);
		$this->template->recipes = $this->recipes->page(
			$paginator->getItemsPerPage(), $paginator->getOffset(), $this->filter, $this->q, $this->sort,
		);
		$this->template->difficultyLabels = RecipeDifficulty::labels();
	}


	public function actionEdit(int $id): void
	{
		$this->recipe = $this->recipes->find($id) ?? $this->error('Recept nebyl nalezen.');
		$this->photos = $this->recipes->photos($id);
		$this->ingredientRows = $this->recipes->ingredients($id);
	}


	public function actionDelete(int $id): void
	{
		$this->actionEdit($id);
		$this->template->recipe = $this->recipe;
	}


	public function renderCreate(): void
	{
		$this->setView('form');
		$this->template->heading = 'Nový recept';
		$this->template->recipe = null;
		$this->template->photos = [];
		$this->template->catalog = $this->catalog();
		$this->template->categoryGroups = CategoryRepository::grouped($this->categoryOptions ??= $this->categories->list());
		$this->template->units = $this->units();
		$this->template->energy = null;
	}


	public function renderEdit(): void
	{
		$this->setView('form');
		$this->template->heading = 'Upravit recept';
		$this->template->recipe = $this->recipe;
		$this->template->photos = $this->photos;
		$this->template->catalog = $this->catalog();
		$this->template->categoryGroups = CategoryRepository::grouped($this->categoryOptions ??= $this->categories->list());
		$this->template->units = $this->units();
		$this->template->energy = $this->recipes->nutrition((int) $this->recipe->id);
		$this->template->nutritionDetails = $this->recipes->nutritionDetails((int) $this->recipe->id);
	}


	protected function createComponentRecipeForm(): Form
	{
		$form = new AdminForm;
		$form->addText('title', 'Název', maxLength: 200)
			->setRequired('Zadejte název receptu.')
			->addRule(Form::MaxLength, 'Název může mít nejvýše %d znaků.', 200);
		$form->addText('slug', 'Adresa receptu', maxLength: 160)
			->addRule(Form::Pattern, 'Použijte malá písmena bez diakritiky, číslice a pomlčky.', '[a-z0-9]+(?:-[a-z0-9]+)*')
			->addRule(Form::MaxLength, 'Adresa může mít nejvýše %d znaků.', 160)
			->setOption('description', 'Prázdná adresa se vytvoří z názvu.');
		$form->addInteger('minutes', 'Doba přípravy v minutách')
			->setRequired('Zadejte dobu přípravy.')
			->addRule(Form::Range, 'Doba přípravy musí být od %d do %d minut.', [1, 65535]);
		$form->addInteger('servings', 'Počet porcí')
			->addRule(Form::Range, 'Počet porcí musí být od 1 do 65535.', [1, 65535]);
		$form->addInteger('kcal_override', 'Vlastní kcal za celou dávku')
			->addRule(Form::Range, 'Zadejte nezápornou hodnotu do %d kcal.', [0, 10000000]);
		$form->addCheckbox('nutrition_batch', 'Uvádět pouze celou dávku bez počtu porcí');
		$form->addSelect('difficulty', 'Náročnost', RecipeDifficulty::labels())
			->setPrompt('Neuvedena');
		$categories = $this->categoryOptions ??= $this->categories->list();
		$form->addCheckboxList('categories', 'Kategorie', array_column($categories, 'name', 'id'));
		$form->addTextArea('description', 'Popis')->setHtmlAttribute('rows', 3)
			->addRule(Form::MaxLength, 'Formátovaný popis je příliš dlouhý.', 16000);
		$form->addHidden('ingredients', json_encode($this->ingredientRows, JSON_THROW_ON_ERROR))
			->setHtmlId('recipe-ingredients-data');
		$form->addHidden('instructions', '[]')->setHtmlId('recipe-procedure-data');
		$form->addHidden('photoPlan')->setHtmlId('recipe-photo-plan');
		$maxPhotoSize = min(5 * 1024 * 1024, Helpers::iniGetSize('upload_max_filesize'));
		$form->addMultiUpload('photos', 'Přidat fotografie')
			->setHtmlAttribute('accept', 'image/jpeg,image/png,image/webp')
			->setHtmlAttribute('data-max-files', (int) ini_get('max_file_uploads'))
			->setHtmlAttribute('data-max-size', $maxPhotoSize)
			->addRule(Form::MimeType, 'Vyberte obrázek JPG, PNG nebo WebP.', ['image/jpeg', 'image/png', 'image/webp'])
			->addRule(Form::MaxFileSize, 'Fotografie je příliš velká.', $maxPhotoSize);
		$form->addCheckboxList('homeTags', 'Výběry na úvodní stránce', RecipeRepository::HomeTags);
		$form->addCheckbox('published', 'Publikováno');
		$form->addSaveButton($this->recipe ? 'Uložit změny' : 'Vytvořit recept', $this->recipe === null);

		if ($this->recipe) {
			$form->setDefaults([
				'title' => $this->recipe->title,
				'slug' => $this->recipe->slug,
				'minutes' => $this->recipe->preparation_minutes,
				'servings' => $this->recipe->servings,
				'kcal_override' => $this->recipe->kcal_override,
				'nutrition_batch' => (bool) $this->recipe->nutrition_batch,
				'difficulty' => $this->recipe->difficulty,
				'categories' => array_column($this->categories->forRecipe((int) $this->recipe->id), 'id'),
				'description' => $this->recipe->description_html ?? RecipeText::fromPlain($this->recipe->description),
				'instructions' => json_encode(
					RecipeProcedure::fromRecipe($this->recipe->instructions, $this->recipe->instructions_html),
					JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
				),
				'homeTags' => array_filter(explode(',', $this->recipe->home_tags)),
				'published' => (bool) $this->recipe->is_published,
			]);
		}

		$form->onRender[] = static function (Form $form): void {
			$description = $form['description'];
			$description->setHtmlAttribute('data-rich-html', RecipeText::sanitize($description->getValue()));
			$procedure = $form['instructions'];
			try {
				$sections = RecipeProcedure::clean($procedure->getValue(), allowIncomplete: true);
			} catch (\InvalidArgumentException) {
				$sections = [];
			}
			$procedure->setHtmlAttribute('data-safe-sections', json_encode($sections, JSON_THROW_ON_ERROR));
		};
		$form->onSuccess[] = $this->saveRecipe(...);
		return $form;
	}


	private function saveRecipe(Form $form, array $values): void
	{
		if (!in_array($this->getAction(), ['create', 'edit'], true)) {
			$this->error();
		}

		$slug = $values['slug'] ?: rtrim(substr(Strings::webalize($values['title']), 0, 160), '-');
		if ($slug === '') {
			$form['slug']->addError('Zadejte adresu obsahující písmena nebo číslice.');
			return;
		}

		$descriptionHtml = RecipeText::sanitize($values['description']);
		$description = RecipeText::toPlain($descriptionHtml);
		if (Strings::length($description) > 2000) {
			$form['description']->addError('Popis může mít nejvýše 2 000 znaků.');
			return;
		}
		try {
			$sections = RecipeProcedure::clean($values['instructions']);
			$ingredients = RecipeIngredients::parse($values['ingredients'], $this->catalog(), $this->units());
			$photoPlan = $this->parsePhotoPlan($values['photoPlan']);
		} catch (\InvalidArgumentException $error) {
			$form->addError($error->getMessage());
			return;
		}
		if ($sections === []) {
			$form->addError('Zadejte alespoň jeden krok.');
			return;
		}
		if ($ingredients === []) {
			$form->addError('Zadejte alespoň jednu surovinu.');
			return;
		}

		$uploads = [];
		$saved = false;
		try {
			$recipe = [
				'title' => $values['title'],
				'slug' => $slug,
				'preparation_minutes' => $values['minutes'],
				'servings' => $values['servings'],
				'kcal_override' => $values['kcal_override'],
				'nutrition_batch' => (int) $values['nutrition_batch'],
				'difficulty' => $values['difficulty'],
				'description' => $description,
				'description_html' => $descriptionHtml,
				'instructions' => json_encode($sections, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
				'instructions_html' => null,
				'home_tags' => implode(',', $values['homeTags']),
				'is_published' => (int) $values['published'],
			];
			$removed = $this->recipes->save(
				$this->recipe ? (int) $this->recipe->id : null,
				$recipe,
				$ingredients,
				function (int $id) use ($values, &$uploads): array {
					foreach ($values['photos'] as $photo) {
						try {
							$uploads[] = $this->photoStorage->store($photo, 'recipes', $id, $values['title']);
						} catch (\Exception $error) {
							throw new \DomainException('Fotografie se nepodařilo uložit. Zkontrolujte formát a rozměry.', previous: $error);
						}
					}
					return $uploads;
				},
				$photoPlan,
				$values['categories'],
			);
			if ($removed === null) {
				$this->error('Recept nebyl nalezen.');
			}
			$saved = true;
		} catch (UniqueConstraintViolationException) {
			$form['slug']->addError('Recept s touto adresou už existuje.');
			return;
		} catch (\DomainException $error) {
			$this->photos = $this->recipe ? $this->recipes->photos((int) $this->recipe->id) : [];
			$form->addError($error->getMessage());
			return;
		} finally {
			if (!$saved) {
				foreach ($uploads as $path) {
					$this->photoStorage->remove($path);
				}
			}
		}

		foreach ($removed as $path) {
			$this->photoStorage->remove($path);
		}
		if ($this->recipe) {
			$this->flashMessage('Změny byly uloženy.', 'recipe-saved');
			$this->redirect('edit', ['id' => (int) $this->recipe->id]);
		}
		$this->flashMessage('Recept byl vytvořen.');
		$this->redirect('default');
	}


	private function parsePhotoPlan(string $value): ?array
	{
		if ($value === '') {
			return null;
		}
		$plan = json_decode($value, true);
		foreach (['order', 'removed'] as $field) {
			$keys = $plan[$field] ?? null;
			if (!is_array($keys) || !array_is_list($keys)) {
				throw new \InvalidArgumentException('Pořadí fotografií se nepodařilo načíst.');
			}
			foreach ($keys as $key) {
				if (!is_string($key) || !preg_match('~^[pu][0-9]+$~D', $key)) {
					throw new \InvalidArgumentException('Pořadí fotografií se nepodařilo načíst.');
				}
			}
		}
		return $plan;
	}


	private function catalog(): array
	{
		return $this->catalog ??= $this->ingredients->list();
	}


	private function units(): array
	{
		return $this->units ??= array_column($this->unitRepository->list(), null, 'code');
	}


	protected function createComponentDeleteForm(): Form
	{
		$form = new AdminForm;
		$form->addSubmit('delete', 'Trvale smazat recept');
		$form->onSuccess[] = function (): void {
			if ($this->getAction() !== 'delete' || $this->recipe === null) {
				$this->error();
			}
			$previous = $this->recipes->delete((int) $this->recipe->id);
			if ($previous === null) {
				$this->error('Recept nebyl nalezen.');
			}
			foreach ($previous as $path) {
				$this->photoStorage->remove($path);
			}
			$this->flashMessage('Recept byl smazán.');
			$this->redirect('default');
		};
		return $form;
	}
}
