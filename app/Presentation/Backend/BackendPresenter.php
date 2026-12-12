<?php declare(strict_types=1);

namespace App\Presentation\Backend;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;


abstract class BackendPresenter extends Presenter
{
	protected function startup(): void
	{
		parent::startup();
		$this->getHttpResponse()->setExpiration(null);
		if (!$this->getUser()->isLoggedIn()) {
			$this->redirect(':Backend:Sign:in');
		}
		if (!$this->getUser()->isInRole('admin')) {
			$this->error('Přístup je vyhrazen správcům.', 403);
		}
	}


	protected function createComponentLogoutForm(): Form
	{
		$form = new Form;
		$form->addSubmit('logout', 'Odhlásit se');
		$form->onSuccess[] = function (): void {
			$this->getUser()->logout(clearIdentity: true);
			$this->redirect(':Backend:Sign:in');
		};
		return $form;
	}
}
