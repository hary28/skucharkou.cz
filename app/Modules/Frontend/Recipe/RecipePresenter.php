<?php declare(strict_types=1);

namespace App\Presentation\Frontend\Recipe;

use App\Model\Recipe\CategoryRepository;
use App\Model\Recipe\RecipeRepository;
use App\Model\Recipe\RecipeDifficulty;
use App\Model\Recipe\RecipeProcedure;
use App\Model\Recipe\RecipeText;
use App\Presentation\SessionPresenter;
use Nette\Application\UI\Form;


final class RecipePresenter extends SessionPresenter
{
	public function __construct(
		private readonly RecipeRepository $recipes,
		private readonly CategoryRepository $categories,
	)
	{
	}


	public function actionFavorite(): void
	{
		$request = $this->getHttpRequest();
		$response = $this->getHttpResponse();
		if (!$request->isMethod('POST')) {
			$response->setHeader('Allow', 'POST');
			$this->error('Nepovolená metoda.', 405);
		}
		if (!$request->isAjax()) {
			$this->error('Neplatný požadavek.', 400);
		}

		$slug = $request->getPost('slug');
		if (!is_string($slug) || !preg_match('~^[a-z0-9-]{1,160}$~D', $slug)) {
			$this->error('Neplatné údaje.', 400);
		}

		$this->recipes->recordFavorite($slug);
		$response->setCode(204);
		$this->terminate();
	}


	protected function createComponentApproveForm(): Form
	{
		$user = $this->getUser();
		if ($this->getAction() !== 'detail' || !$user->isLoggedIn() || !$user->isAllowed('recipeManagement')) {
			$this->error();
		}
		$form = new Form;
		$form->addHidden('version')->setRequired('Obnovte náhled receptu.');
		$form->addSubmit('approve', 'Schválit a zveřejnit');
		$form->onSuccess[] = function (Form $form, array $values): void {
			$slug = (string) $this->getParameter('slug');
			try {
				$this->recipes->approveDraft($slug, $values['version']);
			} catch (\DomainException $error) {
				$form->addError($error->getMessage());
				return;
			}
			$this->flashMessage('Recept byl schválen a zveřejněn.');
			$this->redirect('detail', ['slug' => $slug]);
		};
		return $form;
	}


	public function actionDetail(string $slug): void
	{
		$response = $this->getHttpResponse();
		$response->setExpiration(null);
		$user = $this->getUser();
		$recipe = $this->recipes->findBySlug($slug, includeDrafts: $user->isLoggedIn() && $user->isAllowed('recipeManagement'));
		if (!$recipe) {
			$canonical = $this->recipes->redirectSlug($slug);
			if ($canonical !== null) {
				$this->redirectUrl($this->link('detail', ['slug' => $canonical]), 301);
			}
			$this->error('Recept nebyl nalezen.');
		}

		$this->template->recipe = $recipe;
	}


	public function renderDetail(): void
	{
		$recipe = $this->template->recipe;
		$response = $this->getHttpResponse();
		$preview = !$recipe->is_published;
		if ($preview) {
			$response->setHeader('Cache-Control', 'private, no-store');
			$response->setHeader('X-Robots-Tag', 'noindex, nofollow');
			$response->setHeader('Referrer-Policy', 'same-origin');
			$this['approveForm']['version']->setValue($this->recipes->draftVersion($recipe));
		}
		$this->template->preview = $preview;
		$id = (int) $recipe->id;
		$this->template->recipeCategories = $this->categories->forRecipe($id);
		if (!$preview && $this->getHttpRequest()->isMethod('GET')) {
			$this->recipes->recordView($id);
		}
		$this->template->difficultyLabel = RecipeDifficulty::labels()[$recipe->difficulty ?? ''] ?? null;
		$this->template->photos = $this->recipes->photos($id);
		$this->template->nutrition = $this->recipes->nutrition($id);
		$this->template->ingredients = array_map(static function ($ingredient): array {
			$quantity = $ingredient->quantity === null
				? ''
				: rtrim(rtrim(number_format((float) $ingredient->quantity, 3, ',', ''), '0'), ',');
			return ['name' => $ingredient->name, 'quantity' => $ingredient->quantity, 'unit' => $ingredient->unit,
				'amount' => trim($quantity . ' ' . ($ingredient->unit ?? ''))];
		}, $this->recipes->ingredients($id));
		$this->template->descriptionHtml = $recipe->description_html === null
			? RecipeText::fromPlain($recipe->description)
			: RecipeText::sanitize($recipe->description_html);
		$this->template->procedure = RecipeProcedure::fromRecipe($recipe->instructions, $recipe->instructions_html);
	}
}
