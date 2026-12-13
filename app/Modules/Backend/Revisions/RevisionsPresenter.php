<?php declare(strict_types=1);

namespace App\Presentation\Backend\Revisions;

use App\Model\Recipe\RecipeRepository;
use App\Model\Recipe\RecipeRevisionRepository;
use App\Presentation\Backend\AdminForm;
use App\Presentation\Backend\BackendPresenter;
use Nette\Application\Attributes\Persistent;
use Nette\Application\UI\Form;
use Nette\Database\Row;
use Nette\Database\UniqueConstraintViolationException;


final class RevisionsPresenter extends BackendPresenter
{
	#[Persistent]
	public string $status = 'review';

	private ?Row $revision = null;


	public function __construct(
		private readonly RecipeRevisionRepository $revisions,
		private readonly RecipeRepository $recipes,
	) {
	}


	protected function requiredPermission(): string
	{
		return 'recipeManagement';
	}


	public function renderDefault(int $page = 1): void
	{
		if (!isset(RecipeRevisionRepository::States[$this->status])) {
			$this->error();
		}
		$counts = $this->revisions->counts();
		$pager = $this->paginate($page, (int) ($counts[$this->status] ?? 0));
		$this->template->states = RecipeRevisionRepository::States;
		$this->template->counts = $counts;
		$this->template->status = $this->status;
		$this->template->revisions = $this->revisions->page($this->status, $pager->getItemsPerPage(), $pager->getOffset());
	}


	public function actionDetail(int $id): void
	{
		$this->revision = $this->revisions->find($id) ?? $this->error();
	}


	public function renderDetail(): void
	{
		$this->template->revision = $this->revision;
		$this->template->recipe = $this->recipes->find((int) $this->revision->recipe_id) ?? $this->error();
		$this->template->changes = $this->revisions->comparison($this->revision);
		$this->template->current = $this->revisions->isCurrent($this->revision);
	}


	protected function createComponentDecisionForm(): Form
	{
		$form = new AdminForm;
		$form->addProtection('Platnost formuláře vypršela. Otevřete revizi znovu.');
		$form->addSubmit('approve', 'Schválit a zveřejnit změny')->renderAsButton();
		$form->addSubmit('delete', 'Zamítnout revizi')->renderAsButton();
		$form->onSuccess[] = function (Form $form): void {
			if (!$this->revision || (!$form['approve']->isSubmittedBy() && !$form['delete']->isSubmittedBy())) {
				$this->error();
			}
			$approve = $form['approve']->isSubmittedBy();
			try {
				$this->revisions->decide((int) $this->revision->id, (int) $this->getUser()->getId(), $approve);
			} catch (UniqueConstraintViolationException) {
				$form->addError('Navržená adresa je již obsazená. Revize nebyla zveřejněna.');
				return;
			} catch (\DomainException $e) {
				$form->addError($e->getMessage());
				return;
			}
			$this->flashMessage($approve ? 'Změny byly zveřejněny.' : 'Revize byla zamítnuta.');
			$this->redirect('default', ['status' => 'review']);
		};
		return $form;
	}
}
