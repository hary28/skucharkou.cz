<?php declare(strict_types=1);

namespace App\Presentation\Api\Recipes;

use App\Model\Recipe\ArticleManagementService;
use App\Model\Recipe\McpOAuthService as OAuth;
use App\Model\Recipe\RecipeImportService;
use Nette\Application\BadRequestException;
use Nette\Application\IPresenter;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Application\Responses\TextResponse;
use Nette\Application\Responses\JsonResponse;
use Nette\Database\UniqueConstraintViolationException;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Tracy\Debugger;


final class RecipesPresenter implements IPresenter
{
	public function __construct(
		private readonly IRequest $http,
		private readonly IResponse $response,
		private readonly RecipeImportService $service,
		private readonly ArticleManagementService $articles,
		private readonly OAuth $oauth,
	) {
	}


	public function run(Request $request): Response
	{
		$this->response->setHeader('Cache-Control', 'no-store');
		try {
			$action = $request->getParameter('action');
			$scopes = $this->authenticate($action === 'mcp');
			if ($action === 'mcp') {
				return $this->mcp($scopes);
			}
			$method = $this->http->getMethod();
			$allowed = match ($action) {
				'imports', 'catalog' => ['GET'],
				'recipe' => ['GET', 'PATCH', 'POST'],
				'recipes', 'ingredients' => ['POST'],
				default => throw new BadRequestException('Neznámá cesta.', 404),
			};
			if (!in_array($method, $allowed, true)) {
				$this->response->setHeader('Allow', implode(', ', $allowed));
				throw new BadRequestException('Nepovolená metoda.', 405);
			}
			$id = (int) $request->getParameter('id');
			if ($action === 'recipe' && $id < 1) {
				throw new BadRequestException('Neplatné ID.', 404);
			}
			if ($method === 'GET') {
				return new JsonResponse(match ($action) {
					'imports' => $this->service->pending($this->number('limit', 20, 1, 100), $this->number('after', 0, 0, 4294967295)),
					'catalog' => $this->service->catalog(),
					'recipe' => $this->service->detail($id),
				});
			}
			[$data, $photo] = $this->body();
			$result = match ($action) {
				'ingredients' => $this->service->addIngredient($data, $photo),
				'recipes' => $this->service->save(null, $data, $photo),
				'recipe' => $this->service->save($id, $data, $photo),
			};
			$this->response->setCode(isset($result['revision_id']) ? 202 : ($action === 'recipe' ? 200 : 201));
			return new JsonResponse($result);
		} catch (BadRequestException $e) {
			return $this->error($e->getCode(), $e->getMessage());
		} catch (\JsonException) {
			return $this->error(400, 'Neplatný JSON.');
		} catch (UniqueConstraintViolationException) {
			return $this->error(409, 'Adresa receptu nebo název suroviny už existuje.');
		} catch (\InvalidArgumentException | \DomainException $e) {
			return $this->error(422, $e->getMessage());
		} catch (\Throwable $e) {
			Debugger::log($e);
			return $this->error(500, 'Chyba při zpracování požadavku.');
		}
	}


	private function mcp(array $scopes): Response
	{
		$this->response->setHeader('X-Content-Type-Options', 'nosniff');
		$origin = $this->http->getHeader('Origin');
		if ($origin !== null && !in_array($origin, [$this->http->getUrl()->getHostUrl(), 'https://chatgpt.com'], true)) {
			return $this->error(403, 'Nepovolený původ požadavku.');
		}
		if (!$this->http->isMethod('POST')) {
			$this->response->setHeader('Allow', 'POST');
			return $this->error(405, 'Použijte POST.');
		}
		$version = $this->http->getHeader('MCP-Protocol-Version');
		if ($version !== null && !in_array($version, RecipeMcpServer::Versions, true)) {
			return $this->error(400, 'Nepodporovaná verze MCP.');
		}
		if (strtolower(trim(explode(';', $this->http->getHeader('Content-Type') ?? '')[0])) !== 'application/json') {
			return $this->error(415, 'Očekáván JSON.');
		}
		$body = $this->http->getRawBody() ?? '';
		if (strlen($body) > 7600000) {
			return $this->error(413, 'Příliš velký požadavek.');
		}
		try {
			$message = json_decode($body, false, 32, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			$this->response->setCode(400);
			return new JsonResponse(RecipeMcpServer::error(null, -32700, 'Invalid JSON'));
		}
		$result = (new RecipeMcpServer($this->service, $this->articles, $scopes))->handle($message);
		if ($result === null) {
			$this->response->setCode(202);
			$this->response->setContentType('application/json');
			return new TextResponse('');
		}
		return new JsonResponse($result);
	}


	private function authenticate(bool $mcp): array
	{
		$file = dirname(__DIR__, 4) . '/config/recipe-api.key';
		$key = getenv('RECIPE_API_TOKEN') ?: (is_file($file) ? trim(file_get_contents($file)) : '');
		$header = $this->http->getHeader('Authorization') ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
		if (strlen($key) >= 32 && hash_equals('Bearer ' . $key, $header)) {
			return OAuth::ContentScopes;
		}
		if ($mcp && preg_match('~^Bearer ([A-Za-z0-9_-]{43})$~iD', $header, $match) && ($scopes = $this->oauth->accessScopes($match[1]))) {
			return $scopes;
		}
		if (!$mcp && strlen($key) < 32) {
			throw new BadRequestException('API není nakonfigurováno.', 503);
		}
		$this->response->setHeader('WWW-Authenticate', $mcp
			? 'Bearer ' . (preg_match('~^Bearer ~i', $header) ? 'error="invalid_token", ' : '')
				. 'resource_metadata="' . OAuth::Issuer . '/.well-known/oauth-protected-resource/api/mcp", scope="' . implode(' ', OAuth::ContentScopes) . '"'
			: 'Bearer');
		throw new BadRequestException('Chybí platný přístupový klíč.', 401);
	}


	private function number(string $key, int $default, int $min, int $max): int
	{
		$value = $this->http->getQuery($key) ?? $default;
		$parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
		if ($parsed === false) {
			throw new BadRequestException("Neplatný parametr $key.", 400);
		}
		return $parsed;
	}


	private function body(): array
	{
		$type = strtolower(trim(explode(';', $this->http->getHeader('Content-Type') ?? '')[0]));
		$photo = null;
		if ($type === 'application/json') {
			$json = $this->http->getRawBody();
		} elseif ($type === 'multipart/form-data' && $this->http->isMethod('POST')) {
			$json = $this->http->getPost('data') ?? '{}';
			$photo = $this->http->getFile('photo');
			if (array_diff(array_keys($this->http->getFiles()), ['photo']) || array_diff(array_keys($this->http->getPost()), ['data'])) {
				throw new BadRequestException('Povolená pole jsou data a photo.', 400);
			}
			if ($photo !== null && (!$photo->isOk() || $photo->getSize() > 5 * 1024 * 1024
				|| !in_array($photo->getContentType(), ['image/jpeg', 'image/png', 'image/webp'], true))) {
				throw new BadRequestException('Vyberte JPG, PNG nebo WebP do 5 MB.', 422);
			}
		} else {
			throw new BadRequestException('Očekáván JSON nebo POST multipart/form-data.', 415);
		}
		if (!is_string($json) || strlen($json) > 512000 || !str_starts_with(ltrim($json), '{')) {
			throw new BadRequestException('Očekáván JSON objekt do 512 kB.', 400);
		}
		$data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
		if (!$data && !$photo) {
			throw new BadRequestException('Prázdný požadavek.', 400);
		}
		return [$data, $photo];
	}


	private function error(int $code, string $message): JsonResponse
	{
		$this->response->setCode($code);
		return new JsonResponse(['error' => $message]);
	}
}
