<?php declare(strict_types=1);

namespace App\Presentation\Backend;

use App\Core\ThumbnailCleanup;
use App\Presentation\Adminer\Database\DatabasePresenter;
use Nette\Utils\Paginator;
use App\Presentation\SessionPresenter;


abstract class BackendPresenter extends SessionPresenter
{
	protected function startup(): void
	{
		parent::startup();
		$this->getHttpResponse()->setExpiration(null);
		if (!$this->getUser()->isLoggedIn()) {
			$this->redirect(':Backend:Sign:in');
		}
		if (!$this->getUser()->isAllowed($this->requiredPermission())) {
			$this->error('Přístup je vyhrazen správcům.', 403);
		}
		$this->template->adminerAvailable = $this->getUser()->isAllowed('administration')
			&& is_file(DatabasePresenter::AdminerFile);
		if ($this->isAjax() && $this->supportsFormModal() && in_array($this->getAction(), ['create', 'edit', 'delete'], true)) {
			$this->setLayout('modal');
		}
	}

	protected function paginate(int $page, int $total, int $perPage = 20): Paginator
	{
		ThumbnailCleanup::run();
		$paginator = (new Paginator)
			->setItemsPerPage($perPage)
			->setItemCount($total)
			->setPage(max(1, $page));
		$this->template->paginator = $paginator;
		$this->template->pageNumbers = $this->pageNumbers($paginator->getPage(), $paginator->getPageCount());
		return $paginator;
	}


	/** @return list<int|null> Null marks a gap between page ranges. */
	private function pageNumbers(int $current, int $last): array
	{
		$pages = [];
		$previous = 0;
		foreach ([[1, 3], [$current - 1, $current + 1], [$last - 2, $last]] as [$start, $end]) {
			$start = max($previous + 1, $start);
			if ($start === $previous + 2) {
				$pages[] = $previous + 1;
			} elseif ($start > $previous + 2) {
				$pages[] = null;
			}
			for ($i = $start; $i <= min($end, $last); $i++) {
				$pages[] = $previous = $i;
			}
		}
		return $pages;
	}


	protected function supportsFormModal(): bool
	{
		return true;
	}

	protected function requiredPermission(): string
	{
		return 'userManagement';
	}


	protected function afterLogout(): void
	{
		$this->redirect(':Backend:Sign:in');
	}
}
