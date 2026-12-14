<?php declare(strict_types=1);

namespace App\Presentation\Backend\Connect;

use App\Model\Recipe\McpOAuthService as OAuth;
use App\Presentation\Backend\AdminForm;
use App\Presentation\Backend\BackendPresenter;
use Nette\Application\UI\Form;
use Nette\Security\SimpleIdentity;


final class ConnectPresenter extends BackendPresenter
{
	public function __construct(private readonly OAuth $oauth)
	{
	}


	protected function requiredPermission(): string
	{
		return 'recipeManagement';
	}


	protected function startup(): void
	{
		parent::startup();
		$this->getHttpResponse()->setHeader('Cache-Control', 'no-store');
		$this->getHttpResponse()->setHeader('Referrer-Policy', 'no-referrer');
		$this->getHttpResponse()->setHeader('Content-Security-Policy', "frame-ancestors 'none'");
	}


	public function actionApprove(string $connect): void
	{
		if (!preg_match('~^[0-9a-f]{48}$~D', $connect) || !($pending = $this->getSession('mcpOAuth')->get($connect))) {
			$this->error('Žádost vypršela. Spusťte připojení znovu v ChatGPT.', 400);
		}
		$this->template->scopes = explode(' ', $pending['scope']);
	}


	protected function createComponentConsentForm(): Form
	{
		$form = new AdminForm;
		$form->addProtection('Platnost žádosti vypršela.');
		$form->addSubmit('allow', 'Povolit přístup')->renderAsButton();
		$form->addSubmit('deny', 'Odmítnout')->renderAsButton();
		$form->onSuccess[] = function (Form $form): void {
			$key = $this->getParameter('connect');
			$session = $this->getSession('mcpOAuth');
			if ($this->getAction() !== 'approve' || !is_string($key) || !($pending = $session->get($key))) {
				$this->error();
			}
			$session->remove($key);
			$params = ['iss' => OAuth::Issuer, 'state' => $pending['state']];
			if ($form['allow']->isSubmittedBy()) {
				$identity = $this->getUser()->getIdentity();
				if (!$identity instanceof SimpleIdentity || !isset($identity->sessionVersion)) {
					$this->error('Platnost přihlášení vypršela.', 403);
				}
				$params['code'] = $this->oauth->approve($pending, (int) $identity->getId(), (int) $identity->sessionVersion);
			} else {
				$params['error'] = 'access_denied';
			}
			$this->redirectUrl(OAuth::Callback . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986), 303);
		};
		return $form;
	}


	protected function createComponentRevokeForm(): Form
	{
		$form = new AdminForm;
		$form->addProtection('Platnost formuláře vypršela.');
		$form->addSubmit('delete', 'Odvolat přístup ChatGPT')->renderAsButton();
		$form->onSuccess[] = function (): void {
			if ($this->getAction() !== 'default') {
				$this->error();
			}
			$this->oauth->revoke((int) $this->getUser()->getId());
			$this->flashMessage('Přístup ChatGPT byl odvolán.');
			$this->redirect('default');
		};
		return $form;
	}
}
