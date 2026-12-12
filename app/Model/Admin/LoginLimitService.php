<?php declare(strict_types=1);

namespace App\Model\Admin;

use Nette\Database\Connection;


final class LoginLimitService
{
	private const WindowSeconds = 15 * 60;


	public function __construct(private readonly Connection $database)
	{
	}


	public function allowAttempt(string $address, string $email): bool
	{
		$now = time();
		if (random_int(1, 100) === 1) {
			$this->database->query('DELETE FROM admin_login_limits WHERE expires_at <= ?', $now);
		}

		return $this->database->transaction(function () use ($address, $email, $now): bool {
			return $this->recordAttempt(hash('sha256', 'ip:' . $address), $now, 30)
				&& $this->recordAttempt(hash('sha256', 'email:' . UserRepository::normalizeEmail($email)), $now, 12);
		});
	}


	private function recordAttempt(string $key, int $now, int $limit): bool
	{
		$expiresAt = $now + self::WindowSeconds;
		$this->database->query(
			'INSERT INTO admin_login_limits (limit_key, attempts, expires_at) VALUES (?, 1, ?)
			 ON DUPLICATE KEY UPDATE attempts = IF(expires_at <= ?, 1, LEAST(attempts + 1, ?)),
			 expires_at = IF(expires_at <= ?, ?, expires_at)',
			$key,
			$expiresAt,
			$now,
			$limit + 1,
			$now,
			$expiresAt,
		);
		return (int) $this->database->fetchField('SELECT attempts FROM admin_login_limits WHERE limit_key = ?', $key) <= $limit;
	}
}
