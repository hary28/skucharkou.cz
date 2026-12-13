<?php declare(strict_types=1);

namespace App\Presentation;

use App\Model\User\LoginLimitService;
use Nette\Application\UI\Form;
use Nette\Security\AuthenticationException;


abstract class SignInPresenter extends SessionPresenter
{
	public function __construct(private readonly LoginLimitService $loginLimits)
	{
	}


	public function actionIn(): void
	{
		$this->getHttpResponse()->setExpiration(null);
		if ($this->getUser()->isLoggedIn()) {
			$this->afterLogin();
		}
	}


	protected function createComponentLoginForm(): Form
	{
		$form = new Form;
		$form->addText('email', 'E-mail', maxLength: 254)
			->setRequired('Zadejte e-mail.')
			->addRule(Form::Email, 'Zadejte platný e-mail.')
			->addRule(Form::MaxLength, 'E-mail může mít nejvýše %d znaků.', 254)
			->setHtmlAttribute('autocomplete', 'username');
		$form->addPassword('password', 'Heslo', maxLength: 128)
			->setRequired('Zadejte heslo.')
			->addRule(Form::MaxLength, 'Heslo může mít nejvýše %d znaků.', 128)
			->setHtmlAttribute('autocomplete', 'current-password');
		$form->addSubmit('login', 'Přihlásit se');
		$form->onSuccess[] = $this->signIn(...);
		return $form;
	}


	/** @param array{email: string, password: string} $values */
	private function signIn(Form $form, #[\SensitiveParameter] array $values): void
	{
		if (!$this->loginLimits->allowAttempt($this->getHttpRequest()->getRemoteAddress() ?? '', $values['email'])) {
			$this->getHttpResponse()->setCode(429);
			$form->addError('Příliš mnoho pokusů o přihlášení. Zkuste to později.');
			return;
		}

		try {
			$this->getUser()->login($values['email'], $values['password']);
		} catch (AuthenticationException) {
			$form->addError('E-mail nebo heslo není správné.');
			return;
		}
		$this->afterLogin();
	}


	abstract protected function afterLogin(): void;
}
