<?php declare(strict_types=1);

namespace App\Presentation\Api\OAuth;

use App\Model\Recipe\McpOAuthService as OAuth;
use Nette\Application\IPresenter;
use Nette\Application\LinkGenerator;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\Responses\RedirectResponse;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\Http\Session;
use Nette\Security\User;


final class OAuthPresenter implements IPresenter
{
	public function __construct(
		private readonly OAuth $oauth,
		private readonly IRequest $http,
		private readonly IResponse $response,
		private readonly Session $session,
		private readonly User $user,
		private readonly LinkGenerator $links,
	) {
	}


	public function run(Request $request): Response
	{
		$this->response->setHeader('Cache-Control', 'no-store');
		$this->response->setHeader('Referrer-Policy', 'no-referrer');
		$this->response->setHeader('X-Content-Type-Options', 'nosniff');
		$action = $request->getParameter('action');
		$method = in_array($action, ['register', 'token'], true) ? 'POST' : 'GET';
		if (!$this->http->isMethod($method)) {
			$this->response->setHeader('Allow', $method);
			return $this->error('invalid_request', 405);
		}
		if ($action === 'resource') {
			return new JsonResponse([
				'resource' => OAuth::Resource,
				'authorization_servers' => [OAuth::Issuer],
				'scopes_supported' => OAuth::Scopes,
				'bearer_methods_supported' => ['header'],
			]);
		}
		if ($action === 'metadata') {
			return new JsonResponse([
				'issuer' => OAuth::Issuer,
				'authorization_endpoint' => OAuth::Issuer . '/oauth/authorize',
				'token_endpoint' => OAuth::Issuer . '/oauth/token',
				'registration_endpoint' => OAuth::Issuer . '/oauth/register',
				'authorization_response_iss_parameter_supported' => true,
				'response_types_supported' => ['code'],
				'grant_types_supported' => ['authorization_code', 'refresh_token'],
				'code_challenge_methods_supported' => ['S256'],
				'token_endpoint_auth_methods_supported' => OAuth::Methods,
				'scopes_supported' => OAuth::Scopes,
			]);
		}
		try {
			if ($action === 'authorize') {
				$pending = $this->oauth->authorization($this->http->getQuery());
				$key = bin2hex(random_bytes(24));
				$this->session->getSection('mcpOAuth')->set($key, $pending, '10 minutes');
				$route = $this->user->isLoggedIn() ? 'Backend:Connect:approve' : 'Backend:Sign:in';
				return new RedirectResponse($this->links->link($route, ['connect' => $key]), 303);
			}
			$type = strtolower(trim(explode(';', $this->http->getHeader('Content-Type') ?? '')[0]));
			if ($action === 'register' && $type === 'application/json') {
				$body = $this->http->getRawBody() ?? '';
				if (strlen($body) > 16384) {
					return $this->error('invalid_client_metadata', 413);
				}
				$data = json_decode($body, true, 12, JSON_THROW_ON_ERROR);
				if (!is_array($data)) {
					return $this->error('invalid_client_metadata');
				}
				$result = $this->oauth->register($data, $this->http->getRemoteAddress() ?? '');
				$this->response->setCode(201);
				return new JsonResponse($result);
			}
			if ($action === 'token' && $type === 'application/x-www-form-urlencoded') {
				$auth = $this->http->getHeader('Authorization') ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
				return new JsonResponse($this->oauth->exchange($this->http->getPost(), $auth === '' ? null : $auth));
			}
			return $this->error('invalid_request');
		} catch (\JsonException) {
			return $this->error('invalid_client_metadata');
		} catch (\DomainException $e) {
			return $this->error($e->getMessage(), $e->getMessage() === 'temporarily_unavailable' ? 429 : 400);
		}
	}


	private function error(string $name, int $code = 400): JsonResponse
	{
		$this->response->setCode($code);
		return new JsonResponse(['error' => $name]);
	}
}
