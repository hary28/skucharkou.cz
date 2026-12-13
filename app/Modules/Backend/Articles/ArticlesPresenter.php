<?php declare(strict_types=1);

namespace App\Presentation\Backend\Articles;

use App\Presentation\Backend\AdminForm;
use App\Presentation\Backend\BackendPresenter;
use Nette\Application\UI\Form;
use Nette\Database\Connection;
use Nette\Database\Row;


final class ArticlesPresenter extends BackendPresenter
{
	private ?Row $article = null;


	public function __construct(private readonly Connection $database)
	{
	}


	protected function requiredPermission(): string
	{
		return 'recipeManagement';
	}


	public function renderDefault(int $page = 1): void
	{
		$pager = $this->paginate($page, (int) $this->database->fetchField('SELECT COUNT(*) FROM articles'));
		$this->template->articles = $this->database->fetchAll(
			'SELECT id, title, is_published FROM articles ORDER BY id DESC LIMIT ? OFFSET ?',
			$pager->getItemsPerPage(), $pager->getOffset(),
		);
	}


	public function actionCreate(): void
	{
		$this->setView('form');
		$this->template->heading = 'Nový článek';
	}


	public function actionEdit(int $id): void
	{
		$this->article = $this->database->fetch('SELECT a.id, a.title, a.body, a.is_published, r.slug AS recipe_slug
			FROM articles a LEFT JOIN recipes r ON r.id = a.recipe_id WHERE a.id = ?', $id) ?? $this->error();
		$this->setView('form');
		$this->template->heading = 'Upravit článek';
	}


	public function actionDelete(int $id): void
	{
		$this->actionEdit($id);
		$this->template->heading = 'Smazat článek „' . $this->article->title . '“?';
	}


	protected function createComponentArticleForm(): Form
	{
		$form = new AdminForm;
		$form->addProtection('Platnost formuláře vypršela. Otevřete jej znovu.');
		if ($this->getAction() === 'delete' && $this->article) {
			$form->addSubmit('delete', 'Smazat článek')->renderAsButton();
			$form->onSuccess[] = function (): void {
				$this->database->query('DELETE FROM articles WHERE id = ?', $this->article->id);
				$this->flashMessage('Článek byl smazán.');
				$this->redirect('default');
			};
			return $form;
		}

		$form->addText('title', 'Nadpis')->setRequired()->setMaxLength(200);
		$form->addTextArea('body', 'Text článku', null, 12)->setRequired()->setMaxLength(100000);
		$form->addText('recipe_slug', 'Adresa receptu pro fotografii a odkaz')->setMaxLength(160)->setNullable()
			->setOption('description', 'Zadejte poslední část adresy, například vanilkove-rohlicky.');
		$form->addCheckbox('is_published', 'Publikováno');
		$form->addSaveButton($this->article ? 'Uložit změny' : 'Vytvořit článek', !$this->article);
		if ($this->article) {
			$form->setDefaults((array) $this->article);
		}
		$form->onSuccess[] = function (Form $form, array $values): void {
			if (!in_array($this->getAction(), ['create', 'edit'], true)) {
				$this->error();
			}
			$recipeId = $values['recipe_slug'] !== null
				? $this->database->fetchField('SELECT id FROM recipes WHERE slug = ?', $values['recipe_slug'])
				: null;
			if ($values['recipe_slug'] !== null && !$recipeId) {
				$form['recipe_slug']->addError('Recept s touto adresou neexistuje.');
				return;
			}
			$data = array_intersect_key($values, array_flip(['title', 'body', 'is_published']));
			$data['recipe_id'] = $recipeId;
			if ($this->article) {
				$this->database->query('UPDATE articles SET ? WHERE id = ?', $data, $this->article->id);
			} else {
				$this->database->query('INSERT INTO articles', $data);
			}
			$this->flashMessage($this->article ? 'Změny byly uloženy.' : 'Článek byl vytvořen.');
			$this->redirect('default');
		};
		return $form;
	}
}
