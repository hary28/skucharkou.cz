<?php declare(strict_types=1);

namespace App\Model\Admin;

use Nette\Security\AuthenticationException;
use Nette\Security\Authenticator;
use Nette\Security\IdentityHandler;
use Nette\Security\IIdentity;
use Nette\Security\Passwords;
use Nette\Security\SimpleIdentity;


final class AdminAuthenticator implements Authenticator, IdentityHandler
{
	// Verify a hash even for an unknown or inactive account.
	private const DummyHash = '$argon2id$v=19$m=65536,t=4,p=1$WUE3ak5GcEtIMnNxeVA4ZQ$9ZAfiSjmTpkMAC6yj8oBPRxdo5tTNADJdz/tVPblr0A';


	public function __construct(
		private readonly UserRepository $users,
		private readonly Passwords $passwords,
	) {
	}


	public function authenticate(string $username, #[\SensitiveParameter] string $password): SimpleIdentity
	{
		$account = $this->users->findForLogin($username);
		$valid = $this->passwords->verify($password, $account->password_hash ?? self::DummyHash);
		if (!$valid || $account === null) {
			throw new AuthenticationException;
		}

		return new SimpleIdentity((int) $account->id, 'admin', ['sessionVersion' => (int) $account->session_version]);
	}


	public function sleepIdentity(IIdentity $identity): IIdentity
	{
		return $identity;
	}


	public function wakeupIdentity(IIdentity $identity): ?IIdentity
	{
		if (!$identity instanceof SimpleIdentity || !isset($identity->sessionVersion)) {
			return null;
		}

		$version = $this->users->getActiveSessionVersion((int) $identity->getId());
		return $version === $identity->sessionVersion ? $identity : null;
	}
}
