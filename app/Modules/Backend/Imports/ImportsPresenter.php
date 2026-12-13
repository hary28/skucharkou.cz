<?php declare(strict_types=1);

namespace App\Presentation\Backend\Imports;

use App\Model\Recipe\ImportRepository;
use App\Presentation\Backend\BackendPresenter;
use Nette\Application\Attributes\Persistent;
use Nette\Utils\Strings;


final class ImportsPresenter extends BackendPresenter
{
	#[Persistent]
	public string $q = '';

	#[Persistent]
	public string $status = '';


	public function __construct(private readonly ImportRepository $imports)
	{
	}


	protected function requiredPermission(): string
	{
		return 'recipeManagement';
	}


	protected function beforeRender(): void
	{
		parent::beforeRender();
		if ($this->status !== '' && !isset(ImportRepository::States[$this->status])) {
			$this->error();
		}
		$this->template->states = ImportRepository::States;
		$this->template->reasons = ImportRepository::RejectionReasons;
	}


	public function renderDefault(int $page = 1): void
	{
		$this->q = Strings::truncate(Strings::trim($this->q), 120, '');
		[$items, $total] = $this->imports->search($this->q, $this->status, $page, 20);
		$this->paginate($page, $total);
		$this->template->items = $items;
		$this->template->counts = $this->imports->counts();
		$this->template->query = $this->q;
		$this->template->status = $this->status;
	}


	public function renderDetail(int $id, int $page = 1): void
	{
		$this->template->item = $this->imports->find($id) ?? $this->error();
		$this->template->page = $page;
	}
}
