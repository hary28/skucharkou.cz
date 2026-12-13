<?php declare(strict_types=1);

namespace App\Model\User;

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
		$nowUtc = gmdate('Y-m-d H:i:s', $now);
		$expiresAt = gmdate('Y-m-d H:i:s', $now + self::WindowSeconds);
		if (random_int(1, 100) === 1) {
			$this->database->query('DELETE FROM user_login_limits WHERE expires_at <= ?', $nowUtc);
		}

		return $this->database->transaction(function () use ($address, $email, $nowUtc, $expiresAt): bool {
			return $this->recordAttempt(hash('sha256', 'ip:' . $address), $nowUtc, $expiresAt, 30)
				&& $this->recordAttempt(hash('sha256', 'email:' . UserRepository::normalizeEmail($email)), $nowUtc, $expiresAt, 12);
		});
	}


	private function recordAttempt(string $key, string $nowUtc, string $expiresAt, int $limit): bool
	{
		$this->database->query(
			'INSERT INTO user_login_limits (limit_key, attempts, expires_at) VALUES (?, 1, ?)
			 ON DUPLICATE KEY UPDATE attempts = IF(expires_at <= ?, 1, LEAST(attempts + 1, ?)),
			 expires_at = IF(expires_at <= ?, ?, expires_at)',
			$key,
			$expiresAt,
			$nowUtc,
			$limit + 1,
			$nowUtc,
			$expiresAt,
		);
		return (int) $this->database->fetchField('SELECT attempts FROM user_login_limits WHERE limit_key = ?', $key) <= $limit;
	}
}
