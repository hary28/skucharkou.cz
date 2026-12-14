<?php declare(strict_types=1);

namespace App\Model\Recipe;

use Nette\Database\Connection;
use Nette\Database\Row;


final class McpOAuthService
{
	public const Issuer = 'https://www.skucharkou.cz';
	public const Resource = self::Issuer . '/api/mcp';
	public const Callback = 'https://chatgpt.com/connector_platform_oauth_redirect';
	public const Methods = ['none', 'client_secret_post', 'client_secret_basic'];
	public const ContentScopes = ['recipes', 'articles'];
	public const Scopes = [...self::ContentScopes, 'offline_access'];


	public function __construct(private readonly Connection $db)
	{
	}


	public function register(array $data, string $address): array
	{
		if (($data['redirect_uris'] ?? null) !== [self::Callback]) {
			throw new \DomainException('invalid_redirect_uri');
		}
		$method = $data['token_endpoint_auth_method'] ?? 'client_secret_basic';
		if (!in_array($method, self::Methods, true)) {
			throw new \DomainException('invalid_client_metadata');
		}
		$source = hash('sha256', $address);
		$now = time();
		if ($this->db->fetchField('SELECT COUNT(*) FROM mcp_clients WHERE source_hash = ? AND created_at > ?', $source, $now - 3600) >= 30) {
			throw new \DomainException('temporarily_unavailable');
		}
		$this->db->query('DELETE FROM mcp_grants WHERE expires <= ?', $now);
		$this->db->query('DELETE FROM mcp_clients WHERE created_at < ? AND NOT EXISTS
			(SELECT 1 FROM mcp_grants WHERE client_id = mcp_clients.id)', $now - 90 * 86400);
		$id = bin2hex(random_bytes(16));
		$secret = $method === 'none' ? null : self::randomToken();
		$this->db->query('INSERT INTO mcp_clients', [
			'id' => $id,
			'auth_method' => $method,
			'secret_hash' => $secret === null ? null : hash('sha256', $secret),
			'created_at' => $now,
			'source_hash' => $source,
		]);
		return [
			'client_id' => $id,
			'client_id_issued_at' => $now,
			'client_name' => 'ChatGPT',
			'redirect_uris' => [self::Callback],
			'grant_types' => ['authorization_code', 'refresh_token'],
			'response_types' => ['code'],
			'token_endpoint_auth_method' => $method,
			'scope' => implode(' ', self::Scopes),
		] + ($secret === null ? [] : ['client_secret' => $secret, 'client_secret_expires_at' => 0]);
	}


	public function authorization(array $query): array
	{
		$id = $query['client_id'] ?? '';
		$state = $query['state'] ?? '';
		$challenge = $query['code_challenge'] ?? '';
		$scope = $query['scope'] ?? implode(' ', self::ContentScopes);
		if (!is_string($id) || !is_string($state) || strlen($state) > 2048 || !is_string($scope)
			|| ($query['redirect_uri'] ?? null) !== self::Callback
			|| ($query['response_type'] ?? null) !== 'code'
			|| ($query['resource'] ?? null) !== self::Resource
			|| ($query['code_challenge_method'] ?? null) !== 'S256'
			|| !is_string($challenge) || !preg_match('~^[A-Za-z0-9_-]{43}$~D', $challenge)
			|| !$this->client($id)) {
			throw new \DomainException('invalid_request');
		}
		$scopes = array_unique(explode(' ', trim($scope)));
		if (!array_intersect(self::ContentScopes, $scopes) || array_diff($scopes, self::Scopes)) {
			throw new \DomainException('invalid_scope');
		}
		return ['client' => $id, 'state' => $state, 'challenge' => $challenge, 'scope' => implode(' ', $scopes)];
	}


	public function approve(array $request, int $userId, int $version): string
	{
		$code = self::randomToken();
		$this->db->query('INSERT INTO mcp_grants', [
			'client_id' => $request['client'],
			'user_id' => $userId,
			'session_version' => $version,
			'challenge' => $request['challenge'],
			'scope' => $request['scope'],
			'code_hash' => hash('sha256', $code),
			'expires' => time() + 120,
		]);
		return $code;
	}


	public function exchange(#[\SensitiveParameter] array $data, #[\SensitiveParameter] ?string $basic): array
	{
		if (($data['grant_type'] ?? null) !== 'refresh_token') {
			return $this->issueTokens($data, $basic);
		}

		$status = 'server_error';
		try {
			$result = $this->issueTokens($data, $basic);
			$status = 'success';
			return $result;
		} catch (\DomainException $e) {
			$status = match ($e->getMessage()) {
				'invalid_client', 'invalid_scope', 'invalid_grant' => $e->getMessage(),
				default => 'server_error',
			};
			throw $e;
		} finally {
			error_log('mcp.oauth.refresh result=' . $status);
		}
	}


	private function issueTokens(#[\SensitiveParameter] array $data, #[\SensitiveParameter] ?string $basic): array
	{
		$id = $data['client_id'] ?? '';
		$secret = $data['client_secret'] ?? null;
		$method = $secret === null ? 'none' : 'client_secret_post';
		if ($basic !== null) {
			if ($secret !== null || !preg_match('~^Basic (.+)$~iD', $basic, $m)) {
				throw new \DomainException('invalid_client');
			}
			[$id, $secret] = array_pad(explode(':', base64_decode($m[1], true) ?: '', 2), 2, null);
			$method = 'client_secret_basic';
		}
		$client = is_string($id) ? $this->client($id) : null;
		if (!$client || $method !== $client->auth_method || ($data['client_id'] ?? $id) !== $id
			|| ($method !== 'none' && (!is_string($secret) || !hash_equals($client->secret_hash, hash('sha256', $secret))))) {
			throw new \DomainException('invalid_client');
		}
		$refresh = match ($data['grant_type'] ?? '') {
			'refresh_token' => true,
			'authorization_code' => false,
			default => throw new \DomainException('unsupported_grant_type'),
		};
		$token = $data[$refresh ? 'refresh_token' : 'code'] ?? null;
		if (!is_string($token) || ($data['resource'] ?? ($refresh ? self::Resource : null)) !== self::Resource) {
			throw new \DomainException('invalid_grant');
		}
		$hash = hash('sha256', $token);
		$result = $this->db->transaction(function () use ($id, $refresh, $hash, $data): array|false|null {
			$field = $refresh ? 'refresh_hash' : 'code_hash';
			$row = $this->db->fetch("SELECT g.* FROM mcp_grants g JOIN users u ON u.id = g.user_id
				WHERE g.$field = ? AND g.client_id = ? AND g.expires > ? AND u.is_active = 1
				AND u.role = 'admin' AND g.session_version = u.session_version FOR UPDATE", $hash, $id, time());
			if (!$row) {
				if ($refresh) {
					$deleted = $this->db->query('DELETE FROM mcp_grants WHERE client_id = ? AND id IN
						(SELECT grant_id FROM mcp_used_refresh WHERE token_hash = ?)', $id, $hash);
					if ($deleted->getRowCount()) {
						return false; // Commit revocation before reporting the replay.
					}
				}
				return null;
			}
			$scope = $row->scope;
			if (isset($data['scope'])) {
				$requested = is_string($data['scope']) ? array_unique(explode(' ', trim($data['scope']))) : [];
				$granted = explode(' ', $scope);
				if (!array_intersect(self::ContentScopes, $requested) || array_diff($requested, $granted)
					|| (!$refresh && array_diff($granted, $requested))) {
					throw new \DomainException('invalid_scope');
				}
				$scope = implode(' ', array_intersect($granted, $requested));
			}
			if ($refresh) {
				$this->db->query('INSERT INTO mcp_used_refresh', ['token_hash' => $hash, 'grant_id' => $row->id]);
			} else {
				$verifier = $data['code_verifier'] ?? '';
				if (($data['redirect_uri'] ?? null) !== self::Callback || !is_string($verifier)
					|| !preg_match('~^[a-zA-Z0-9._\~-]{43,128}$~D', $verifier)
					|| !hash_equals($row->challenge, self::encode(hash('sha256', $verifier, true)))) {
					return null;
				}
			}
			$access = self::randomToken();
			$next = self::randomToken();
			$now = time();
			$ttl = 3600;
			$this->db->query('UPDATE mcp_grants SET ? WHERE id = ?', [
				'code_hash' => null,
				'access_hash' => hash('sha256', $access),
				'refresh_hash' => hash('sha256', $next),
				'scope' => $scope,
				'access_until' => $now + $ttl,
				'expires' => $now + 90 * 86400,
			], $row->id);
			return [
				'access_token' => $access,
				'token_type' => 'Bearer',
				'expires_in' => $ttl,
				'refresh_token' => $next,
				'scope' => $scope,
			];
		});
		if ($result === false) {
			error_log('mcp.oauth.replay action=grant_revoked');
			throw new \DomainException('invalid_grant');
		}
		return $result ?? throw new \DomainException('invalid_grant');
	}


	public function accessScopes(#[\SensitiveParameter] string $token): array
	{
		$scope = $this->db->fetchField("SELECT g.scope FROM mcp_grants g JOIN users u ON u.id = g.user_id
			WHERE g.access_hash = ? AND g.access_until > ? AND g.expires > ? AND u.is_active = 1
			AND u.role = 'admin' AND g.session_version = u.session_version", hash('sha256', $token), time(), time());
		return $scope ? array_values(array_intersect(self::ContentScopes, explode(' ', $scope))) : [];
	}


	public function revoke(int $userId): void
	{
		$this->db->query('DELETE FROM mcp_grants WHERE user_id = ?', $userId);
	}


	private function client(string $id): ?Row
	{
		return preg_match('~^[a-f0-9]{32}$~D', $id)
			? $this->db->fetch('SELECT * FROM mcp_clients WHERE id = ?', $id)
			: null;
	}


	private static function randomToken(): string
	{
		return self::encode(random_bytes(32));
	}


	private static function encode(string $bytes): string
	{
		return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
	}
}
