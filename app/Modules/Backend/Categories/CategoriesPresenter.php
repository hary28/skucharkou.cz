<?php declare(strict_types=1);

namespace App\Presentation\Backend\Categories;

use App\Model\Recipe\CategoryRepository;
use App\Presentation\Backend\AdminForm;
use App\Presentation\Backend\BackendPresenter;
use Nette\Application\UI\Form;
use Nette\Database\Row;
use Nette\Database\UniqueConstraintViolationException;
use App\Model\Recipe\PhotoStorageService;
use Nette\Forms\Helpers;
use Nette\Utils\Strings;


final class CategoriesPresenter extends BackendPresenter
{
	private ?Row $category = null;


	public function __construct(
		private readonly CategoryRepository $categories,
		private readonly PhotoStorageService $photos,
	) {
	}


	protected function requiredPermission(): string
	{
		return 'catalogManagement';
	}


	public function renderDefault(): void
	{
		$this->template->groups = CategoryRepository::grouped($this->categories->list());
	}


	public function actionEdit(int $id): void
	{
		$this->category = $this->categories->find($id) ?? $this->error('Kategorie nebyla nalezena.');
	}


	public function actionDelete(int $id): void
	{
		$this->actionEdit($id);
		$this->template->category = $this->category;
	}


	public function renderCreate(): void
	{
		$this->setView('form');
		$this->template->heading = 'Nová kategorie';
	}


	public function renderEdit(): void
	{
		$this->setView('form');
		$this->template->heading = 'Upravit kategorii';
		$this->template->photoPath = $this->category->image_path;
	}


	protected function createComponentCategoryForm(): Form
	{
		$form = new AdminForm;
		$form->addProtection('Platnost formuláře vypršela. Otevřete jej znovu.');
		$form->addSelect('section_code', 'Sekce', array_column($this->categories->sections(), 'name', 'code'))
			->setRequired('Vyberte sekci.');
		$parents = [];
		foreach ($this->categories->list() as $item) {
			if ($item->parent_id === null && $item->id !== $this->category?->id) {
				$parents[$item->section_name][$item->id] = $item->name;
			}
		}
		$form->addSelect('parent_id', 'Nadřazená kategorie', $parents)->setPrompt('Bez nadřazené kategorie');
		$form->addInteger('sort_order', 'Pořadí v sekci')->setDefaultValue(100)
			->setRequired()->addRule(Form::Range, 'Pořadí musí být od 0 do 65535.', [0, 65535]);
		$form->addText('name', 'Název kategorie', maxLength: 100)->setRequired('Zadejte název.');
		$form->addText('slug', 'Adresa kategorie', maxLength: 120)
			->addRule(Form::Pattern, 'Použijte malá písmena, číslice a pomlčky.', '[a-z0-9-]+')
			->setOption('description', 'Prázdná adresa se vytvoří z názvu.');
		$form->addTextArea('description', 'Úvodní text kategorie')
			->setHtmlAttribute('rows', 4)
			->addRule(Form::MaxLength, 'Úvod může mít nejvýše %d znaků.', 1500);
		$form->addTextArea('meta_description', 'SEO popis')
			->setHtmlAttribute('rows', 3)
			->setOption('description', 'Krátké shrnutí pro vyhledávače. Pokud ho nevyplníte, použije se začátek úvodu.')
			->addRule(Form::MaxLength, 'SEO popis může mít nejvýše %d znaků.', 255);
		$form->addUpload('photo', 'Fotografie do záhlaví')
			->setHtmlAttribute('accept', 'image/jpeg,image/png,image/webp')
			->addRule(Form::MimeType, 'Vyberte obrázek JPG, PNG nebo WebP.', ['image/jpeg', 'image/png', 'image/webp'])
			->addRule(Form::MaxFileSize, 'Fotografie je příliš velká.', min(5 * 1024 * 1024, Helpers::iniGetSize('upload_max_filesize')));
		if ($this->category?->image_path) {
			$form->addCheckbox('removePhoto', 'Odebrat stávající fotografii');
		}
		$form->addSaveButton($this->category ? 'Uložit změny' : 'Vytvořit kategorii', !$this->category);
		if ($this->category) {
			$form->setDefaults([
				'section_code' => $this->category->section_code,
				'parent_id' => $this->category->parent_id,
				'sort_order' => $this->category->sort_order,
				'name' => $this->category->name,
				'slug' => $this->category->slug,
				'description' => $this->category->description,
				'meta_description' => $this->category->meta_description,
			]);
		}

		$form->onSuccess[] = function (Form $form, array $values): void {
			if (!in_array($this->getAction(), ['create', 'edit'], true)) {
				$this->error();
			}
			$slug = $values['slug'] ?: rtrim(substr(Strings::webalize($values['name']), 0, 120), '-');
			if ($slug === '') {
				$form['slug']->addError('Zadejte adresu kategorie.');
				return;
			}
			$fields = [
				'section_code' => $values['section_code'],
				'parent_id' => $values['parent_id'],
				'sort_order' => $values['sort_order'],
				'name' => $values['name'],
				'slug' => $slug,
				'description' => $values['description'],
				'meta_description' => $values['meta_description'],
			];
			$newPhoto = null;
			$storePhoto = null;
			if ($values['photo']->isOk()) {
				$storePhoto = function (int $id) use ($values, &$newPhoto): string {
					try {
						return $newPhoto = $this->photos->store($values['photo'], 'categories', $id);
					} catch (\Exception $error) {
						throw new \DomainException('Fotografii se nepodařilo uložit. Zkontrolujte formát a rozměry.', previous: $error);
					}
				};
			} elseif ($values['removePhoto'] ?? false) {
				$fields['image_path'] = null;
			}
			$saved = false;
			try {
				$previous = $this->categories->save($this->category?->id, $fields, $storePhoto);
				$saved = true;
			} catch (UniqueConstraintViolationException) {
				$form->addError('Kategorie s tímto názvem nebo adresou už existuje.');
				return;
			} catch (\DomainException $error) {
				$form->addError($error->getMessage());
				return;
			} finally {
				if (!$saved) {
					$this->photos->remove($newPhoto);
				}
			}
			$this->photos->remove($previous);
			$this->flashMessage('Kategorie byla uložena.');
			$this->redirect('default');
		};
		return $form;
	}


	protected function createComponentDeleteForm(): Form
	{
		$form = new AdminForm;
		$form->addProtection('Platnost formuláře vypršela. Otevřete potvrzení znovu.');
		$form->addSubmit('delete', 'Smazat kategorii')->renderAsButton();
		$form->onSuccess[] = function (Form $form): void {
			if ($this->getAction() !== 'delete' || !$this->category) {
				$this->error();
			}
			try {
				$this->photos->remove($this->categories->delete((int) $this->category->id));
			} catch (\DomainException $error) {
				$form->addError($error->getMessage());
				return;
			}
			$this->flashMessage('Kategorie byla smazána.');
			$this->redirect('default');
		};
		return $form;
	}
}
