<?php declare(strict_types=1);

namespace App\Presentation\Backend\Users;

use App\Model\Admin\UserRepository;
use App\Presentation\Backend\BackendPresenter;
use Nette\Application\UI\Form;
use Nette\Database\Row;
use Nette\Database\UniqueConstraintViolationException;
use Nette\Security\SimpleIdentity;


final class UsersPresenter extends BackendPresenter
{
	private ?Row $account = null;


	public function __construct(private readonly UserRepository $users)
	{
	}


	public function renderDefault(): void
	{
		$this->template->accounts = $this->users->list();
	}


	public function actionEdit(int $id): void
	{
		$this->account = $this->users->find($id) ?? $this->error('Účet nebyl nalezen.');
	}


	public function renderCreate(): void
	{
		$this->setView('form');
		$this->template->heading = 'Nový uživatel';
	}


	public function renderEdit(): void
	{
		$this->setView('form');
		$this->template->heading = 'Upravit uživatele';
	}


	protected function createComponentUserForm(): Form
	{
		$form = new Form;
		$form->addText('name', 'Jméno', maxLength: 120)
			->setRequired('Zadejte jméno.')
			->addRule(Form::MaxLength, 'Jméno může mít nejvýše %d znaků.', 120)
			->setHtmlAttribute('autocomplete', 'name');
		$form->addText('email', 'E-mail', maxLength: 254)
			->setRequired('Zadejte e-mail.')
			->addRule(Form::Email, 'Zadejte platný e-mail.')
			->addRule(Form::MaxLength, 'E-mail může mít nejvýše %d znaků.', 254)
			->setHtmlAttribute('autocomplete', 'off');
		$password = $form->addPassword('password', $this->account ? 'Nové heslo' : 'Heslo', maxLength: 128)
			->addRule(Form::MinLength, 'Heslo musí mít alespoň %d znaků.', 15)
			->addRule(Form::MaxLength, 'Heslo může mít nejvýše %d znaků.', 128)
			->setHtmlAttribute('autocomplete', 'new-password');
		if ($this->account === null) {
			$password->setRequired('Zadejte heslo.');
		} else {
			$password->setOption('description', 'Prázdné pole ponechá dosavadní heslo.');
			$form->setDefaults(['name' => $this->account->name, 'email' => $this->account->email]);
			if ((int) $this->account->id !== (int) $this->getUser()->getId()) {
				$form->addCheckbox('active', 'Aktivní účet')
					->setDefaultValue((bool) $this->account->is_active)
					->setOption('description', 'Deaktivace ukončí přihlášení tohoto uživatele.');
			}
		}
		$form->addSubmit('save', $this->account ? 'Uložit změny' : 'Vytvořit účet');
		$form->onSuccess[] = $this->saveUser(...);
		return $form;
	}


	/** @param array{name: string, email: string, password: string, active?: bool} $values */
	private function saveUser(Form $form, #[\SensitiveParameter] array $values): void
	{
		$identity = $this->getUser()->getIdentity();
		assert($identity instanceof SimpleIdentity);

		$password = $values['password'] === '' ? null : $values['password'];
		try {
			if ($this->account === null) {
				assert($password !== null);
				$this->users->create($values['name'], $values['email'], $password);
			} elseif (!$this->users->update(
				(int) $this->account->id,
				(int) $identity->getId(),
				$identity->sessionVersion,
				$values['name'],
				$values['email'],
				$values['active'] ?? null,
				$password,
			)) {
				$this->error('Účet nelze upravit.', 403);
			}
		} catch (UniqueConstraintViolationException) {
			$form['email']->addError('Účet s tímto e-mailem už existuje.');
			return;
		}

		if ($this->account && (int) $this->account->id === (int) $identity->getId() && $password !== null) {
			$this->getUser()->logout(clearIdentity: true);
			$this->flashMessage('Heslo bylo změněno. Přihlaste se novým heslem.');
			$this->redirect(':Backend:Sign:in');
		}
		$this->flashMessage($this->account ? 'Změny byly uloženy.' : 'Účet byl vytvořen.');
		$this->redirect('default');
	}
}
