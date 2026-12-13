<?php declare(strict_types=1);

namespace App\Model\User;

use Nette\Database\Connection;
use Nette\Database\Row;
use Nette\Security\Passwords;
use Nette\Security\SimpleIdentity;
use Nette\Utils\Strings;


final class UserRepository
{
	public function __construct(
		private readonly Connection $database,
		private readonly Passwords $passwords,
	) {
	}


	/** @return list<Row> */
	public function list(): array
	{
		return $this->database->fetchAll('SELECT id, name, email, role, is_active FROM users ORDER BY name, id');
	}


	public function find(int $id): ?Row
	{
		return $this->database->fetch('SELECT id, name, email, role, is_active FROM users WHERE id = ?', $id);
	}


	public function findForLogin(string $email): ?Row
	{
		return $this->database->fetch(
			'SELECT id, password_hash, role, session_version FROM users WHERE email = ? AND is_active = 1',
			self::normalizeEmail($email),
		);
	}


	public function findActiveSession(int $id): ?Row
	{
		return $this->database->fetch('SELECT role, session_version FROM users WHERE id = ? AND is_active = 1', $id);
	}


	public function create(
		string $name,
		string $email,
		#[\SensitiveParameter] string $password,
		UserRole $role,
		?SimpleIdentity $actor = null,
	): bool
	{
		$values = [
			'name' => $name,
			'email' => self::normalizeEmail($email),
			'password_hash' => $this->passwords->hash($password),
			'role' => $role->value,
		];

		return $this->database->transaction(function () use ($values, $actor): bool {
			if ($actor !== null) {
				$account = $this->database->fetch(
					'SELECT role, is_active, session_version FROM users WHERE id = ? FOR UPDATE',
					$actor->getId(),
				);
				if (!$this->hasAdminSession($account, $actor)) {
					return false;
				}
			}

			$this->database->query('INSERT INTO users', $values);
			return true;
		});
	}


	public function update(
		int $id,
		SimpleIdentity $actor,
		string $name,
		string $email,
		?UserRole $role,
		?bool $active,
		#[\SensitiveParameter] ?string $password,
	): bool
	{
		$passwordHash = $password === null ? null : $this->passwords->hash($password);
		$actorId = (int) $actor->getId();

		return $this->database->transaction(function () use ($id, $actor, $actorId, $name, $email, $role, $active, $passwordHash): bool {
			// Lock both rows in the same order so two admins cannot revoke each other's access.
			$rows = $this->database->fetchAll(
				'SELECT id, role, is_active, session_version FROM users WHERE id IN (?, ?) ORDER BY id FOR UPDATE',
				$actorId,
				$id,
			);
			$accounts = array_column($rows, null, 'id');
			$account = $accounts[$id] ?? null;
			if (!$this->hasAdminSession($accounts[$actorId] ?? null, $actor) || !$account) {
				return false;
			}

			$wasActive = (bool) $account->is_active;
			$isOwnAccount = $id === $actorId;
			$isActive = $isOwnAccount ? $wasActive : ($active ?? $wasActive);
			$newRole = $isOwnAccount ? $account->role : ($role?->value ?? $account->role);
			$changes = [
				'name' => $name,
				'email' => self::normalizeEmail($email),
				'role' => $newRole,
				'is_active' => (int) $isActive,
			];
			if ($passwordHash !== null) {
				$changes['password_hash'] = $passwordHash;
			}
			if ($passwordHash !== null || $isActive !== $wasActive || $newRole !== $account->role) {
				$changes['session_version'] = (int) $account->session_version + 1;
			}

			$this->database->query('UPDATE users SET ? WHERE id = ?', $changes, $id);
			return true;
		});
	}


	private function hasAdminSession(?Row $account, SimpleIdentity $identity): bool
	{
		return $account !== null
			&& (bool) $account->is_active
			&& $account->role === UserRole::Admin->value
			&& (int) $account->session_version === $identity->sessionVersion;
	}


	public static function normalizeEmail(string $email): string
	{
		return Strings::lower(trim($email));
	}
}
