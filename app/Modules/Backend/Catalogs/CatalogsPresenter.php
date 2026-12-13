<?php declare(strict_types=1);

namespace App\Presentation\Backend\Catalogs;

use App\Presentation\Backend\BackendPresenter;


final class CatalogsPresenter extends BackendPresenter
{
	protected function requiredPermission(): string
	{
		return 'catalogManagement';
	}
}
