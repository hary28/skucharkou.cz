<?php declare(strict_types=1);

namespace App\Model\Admin;

use Nette\Database\Connection;
use Nette\Database\Row;
use Nette\Security\Passwords;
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
		return $this->database->fetchAll('SELECT id, name, email, is_active FROM admin_users ORDER BY name, id');
	}


	public function find(int $id): ?Row
	{
		return $this->database->fetch('SELECT id, name, email, is_active FROM admin_users WHERE id = ?', $id);
	}


	public function findForLogin(string $email): ?Row
	{
		return $this->database->fetch(
			'SELECT id, password_hash, session_version FROM admin_users WHERE email = ? AND is_active = 1',
			self::normalizeEmail($email),
		);
	}


	public function getActiveSessionVersion(int $id): ?int
	{
		$version = $this->database->fetchField('SELECT session_version FROM admin_users WHERE id = ? AND is_active = 1', $id);
		return $version === null ? null : (int) $version;
	}


	public function create(string $name, string $email, #[\SensitiveParameter] string $password): void
	{
		$this->database->query('INSERT INTO admin_users', [
			'name' => $name,
			'email' => self::normalizeEmail($email),
			'password_hash' => $this->passwords->hash($password),
		]);
	}


	public function update(
		int $id,
		int $actorId,
		int $actorSessionVersion,
		string $name,
		string $email,
		?bool $active,
		#[\SensitiveParameter] ?string $password,
	): bool
	{
		$passwordHash = $password === null ? null : $this->passwords->hash($password);

		return $this->database->transaction(function () use ($id, $actorId, $actorSessionVersion, $name, $email, $active, $passwordHash): bool {
			// Lock both rows in the same order so two admins cannot deactivate each other.
			$rows = $this->database->fetchAll(
				'SELECT id, is_active, session_version FROM admin_users WHERE id IN (?, ?) ORDER BY id FOR UPDATE',
				$actorId,
				$id,
			);
			$accounts = array_column($rows, null, 'id');
			$actor = $accounts[$actorId] ?? null;
			$account = $accounts[$id] ?? null;
			if (!$actor || !(bool) $actor->is_active || (int) $actor->session_version !== $actorSessionVersion || !$account) {
				return false;
			}

			$wasActive = (bool) $account->is_active;
			$isActive = $id === $actorId ? $wasActive : ($active ?? $wasActive);
			$changes = [
				'name' => $name,
				'email' => self::normalizeEmail($email),
				'is_active' => (int) $isActive,
			];
			if ($passwordHash !== null) {
				$changes['password_hash'] = $passwordHash;
			}
			if ($passwordHash !== null || $isActive !== $wasActive) {
				$changes['session_version'] = (int) $account->session_version + 1;
			}

			$this->database->query('UPDATE admin_users SET ? WHERE id = ?', $changes, $id);
			return true;
		});
	}


	public static function normalizeEmail(string $email): string
	{
		return Strings::lower(trim($email));
	}
}
