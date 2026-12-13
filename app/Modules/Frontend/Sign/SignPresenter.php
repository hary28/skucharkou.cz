<?php declare(strict_types=1);

namespace App\Presentation\Frontend\Sign;

use App\Presentation\SignInPresenter;


final class SignPresenter extends SignInPresenter
{
	protected function afterLogin(): void
	{
		$this->redirect(':Frontend:Home:default');
	}
}
