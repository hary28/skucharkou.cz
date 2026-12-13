<?php declare(strict_types=1);

namespace App\Presentation\Backend\Sign;

use App\Presentation\Backend\AdminForm;
use App\Presentation\SignInPresenter;
use Nette\Application\UI\Form;


final class SignPresenter extends SignInPresenter
{
	#[\Nette\Application\Attributes\Persistent]
	public string $connect = '';


	protected function createComponentLoginForm(): Form
	{
		return AdminForm::applyStyles(parent::createComponentLoginForm());
	}


	protected function afterLogin(): void
	{
		if ($this->getUser()->isAllowed('administration')) {
			if (preg_match('~^[0-9a-f]{48}$~D', $this->connect) && $this->getSession('mcpOAuth')->get($this->connect)) {
				$this->redirect(':Backend:Connect:approve', ['connect' => $this->connect]);
			}
			$this->redirect(':Backend:Dashboard:default');
		}

		$this->flashMessage('Tento účet nemá přístup do administrace.');
		$this->redirect(':Frontend:Home:default');
	}
}
