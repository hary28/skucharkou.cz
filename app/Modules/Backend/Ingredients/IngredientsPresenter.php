<?php declare(strict_types=1);

namespace App\Presentation\Backend\Ingredients;

use App\Model\Recipe\IngredientRepository;
use App\Model\Recipe\PhotoStorageService;
use App\Presentation\Backend\AdminForm;
use App\Presentation\Backend\BackendPresenter;
use Nette\Application\Attributes\Persistent;
use Nette\Application\UI\Form;
use Nette\Database\Row;
use Nette\Database\UniqueConstraintViolationException;
use Nette\Forms\Helpers;
use Nette\Utils\Strings;


final class IngredientsPresenter extends BackendPresenter
{
	#[Persistent]
	public string $q = '';

	#[Persistent]
	public string $status = '';

	private ?Row $ingredient = null;


	public function __construct(
		private readonly IngredientRepository $ingredients,
		private readonly PhotoStorageService $photoStorage,
	) {
	}


	protected function requiredPermission(): string
	{
		return 'recipeManagement';
	}


	public function renderDefault(int $page = 1): void
	{
		$this->q = Strings::truncate(Strings::trim($this->q), 120, '');
		$this->template->query = $this->q;
		$approved = match ($this->status) {
			'' => null,
			'review' => false,
			'approved' => true,
			default => $this->error(),
		};
		$pending = $this->ingredients->count(false, $this->q);
		$accepted = $this->ingredients->count(true, $this->q);
		$counts = ['' => $pending + $accepted, 'review' => $pending, 'approved' => $accepted];
		$paginator = $this->paginate($page, $counts[$this->status]);
		$this->template->counts = $counts;
		$this->template->status = $this->status;
		$this->template->ingredients = $this->ingredients->page(
			$paginator->getItemsPerPage(), $paginator->getOffset(), $approved, $this->q,
		);
	}


	public function actionEdit(int $id): void
	{
		$this->ingredient = $this->ingredients->find($id, approvedOnly: false) ?? $this->error('Surovina nebyla nalezena.');
	}

	public function actionDelete(int $id): void
	{
		$this->actionEdit($id);
	}


	public function renderDelete(): void
	{
		$this->template->ingredient = $this->ingredient;
		$this->template->usedInRecipes = $this->ingredients->isUsedInRecipes((int) $this->ingredient->id);
	}


	protected function createComponentDeleteForm(): Form
	{
		$form = new AdminForm;
		$form->addProtection('Platnost formuláře vypršela. Otevřete potvrzení znovu.');
		$form->addSubmit('delete', 'Smazat surovinu')->renderAsButton();
		$form->onSuccess[] = function (): void {
			if ($this->getAction() !== 'delete' || $this->ingredient === null) {
				$this->error();
			}
			$photo = $this->ingredients->delete((int) $this->ingredient->id);
			if ($photo === false) {
				$this->error('Surovina nebyla nalezena.');
			}
			$this->photoStorage->remove($photo);
			$this->flashMessage('Surovina byla smazána.');
			$this->redirect('default');
		};
		return $form;
	}


	public function renderCreate(): void
	{
		$this->prepareFormView('Nová surovina');
	}


	public function renderEdit(): void
	{
		$this->prepareFormView('Upravit surovinu');
	}


	private function prepareFormView(string $heading): void
	{
		$this->setView('form');
		$this->template->heading = $heading;
		$this->template->photoPath = $this->ingredient?->image_path;
	}


	protected function createComponentIngredientForm(): Form
	{
		$form = new AdminForm;
		$form->addText('name', 'Název suroviny', maxLength: 200)
			->setRequired('Zadejte název.')
			->addRule(Form::MaxLength, 'Název může mít nejvýše %d znaků.', 200);
		$form->addText('energy', 'Energetická hodnota (kcal / 100 g)')
			->setHtmlAttribute('inputmode', 'decimal')
			->addRule(Form::Pattern, 'Použijte číslo s nejvýše dvěma desetinnými místy.', '[0-9]{1,5}(?:[.,][0-9]{1,2})?');
		foreach (['protein_per_100g' => 'Bílkoviny', 'fat_per_100g' => 'Tuky', 'carbs_per_100g' => 'Sacharidy', 'fiber_per_100g' => 'Vláknina'] as $key => $label) {
			$form->addText($key, $label . ' (g / 100 g)')
				->setHtmlAttribute('inputmode', 'decimal')
				->addRule(Form::Pattern, 'Zadejte 0 až 100 g na dvě desetinná místa.', '(?:[0-9]{1,2}(?:[.,][0-9]{1,2})?|100(?:[.,]0{1,2})?)');
		}
		$form->addText('macro_source', 'Zdroj živin', maxLength: 255);
		$form->addText('source', 'Zdroj hodnoty', maxLength: 255)
			->addRule(Form::MaxLength, 'Zdroj může mít nejvýše %d znaků.', 255);
		$form->addUpload('photo', 'Fotografie')
			->setHtmlAttribute('accept', 'image/jpeg,image/png,image/webp')
			->addRule(Form::MimeType, 'Vyberte obrázek JPG, PNG nebo WebP.', ['image/jpeg', 'image/png', 'image/webp'])
			->addRule(Form::MaxFileSize, 'Fotografie je příliš velká.', min(5 * 1024 * 1024, Helpers::iniGetSize('upload_max_filesize')));
		if ($this->ingredient?->image_path) {
			$form->addCheckbox('removePhoto', 'Odebrat stávající fotografii');
		}
		$form->addCheckbox('approved', 'Schváleno pro veřejný katalog')
			->setDefaultValue($this->ingredient === null || (bool) $this->ingredient->is_approved);
		$form->addSaveButton($this->ingredient ? 'Uložit změny' : 'Přidat surovinu', $this->ingredient === null);
		if ($this->ingredient) {
			$form->setDefaults([
				'name' => $this->ingredient->name,
				'energy' => $this->ingredient->kcal_per_100g,
				'protein_per_100g' => $this->ingredient->protein_per_100g,
				'fat_per_100g' => $this->ingredient->fat_per_100g,
				'carbs_per_100g' => $this->ingredient->carbs_per_100g,
				'fiber_per_100g' => $this->ingredient->fiber_per_100g,
				'macro_source' => $this->ingredient->macro_source,
				'source' => $this->ingredient->nutrition_source,
			]);
		}
		$form->onSuccess[] = $this->saveIngredient(...);
		return $form;
	}


	private function saveIngredient(Form $form, array $values): void
	{
		if (!in_array($this->getAction(), ['create', 'edit'], true)) {
			$this->error();
		}

		$fields = [
			'name' => $values['name'],
			'kcal_per_100g' => $values['energy'] === '' ? null : str_replace(',', '.', $values['energy']),
			'nutrition_source' => $values['source'],
			'is_approved' => (int) $values['approved'],
		];
		foreach (['protein_per_100g', 'fat_per_100g', 'carbs_per_100g', 'fiber_per_100g'] as $key) {
			$fields[$key] = $values[$key] === '' ? null : str_replace(',', '.', $values[$key]);
		}
		$fields['macro_source'] = $values['macro_source'];
		$newPhoto = null;
		$storePhoto = null;
		if ($values['photo']->isOk()) {
			$storePhoto = function (int $id) use ($values, &$newPhoto): string {
				try {
					return $newPhoto = $this->photoStorage->store($values['photo'], 'ingredients', $id, $values['name']);
				} catch (\Exception $error) {
					throw new \DomainException('Fotografii se nepodařilo uložit. Zkontrolujte formát a rozměry.', previous: $error);
				}
			};
		} elseif ($values['removePhoto'] ?? false) {
			$fields['image_path'] = null;
		}

		$saved = false;
		try {
			$previous = $this->ingredients->save($this->ingredient ? (int) $this->ingredient->id : null, $fields, $storePhoto);
			if ($previous === false) {
				$this->error('Surovina nebyla nalezena.');
			}
			$saved = true;
		} catch (\DomainException $error) {
			$form['photo']->addError($error->getMessage());
			return;
		} catch (UniqueConstraintViolationException) {
			$form['name']->addError('Surovina s tímto názvem už existuje.');
			return;
		} finally {
			if (!$saved) {
				$this->photoStorage->remove($newPhoto);
			}
		}
		$this->photoStorage->remove($previous);
		$this->flashMessage('Surovina byla uložena.');
		$this->redirect('default');
	}
}
