<?php declare(strict_types=1);

namespace App\Presentation\Adminer\Database;

use Nette\Application\BadRequestException;
use Nette\Application\IPresenter;
use Nette\Application\LinkGenerator;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Application\Responses\CallbackResponse;
use Nette\Application\Responses\RedirectResponse;
use Nette\Database\Connection;
use Nette\Http\IResponse;
use Nette\Http\Session;
use Nette\Security\User;
use Nette\Utils\FileSystem;
use Tracy\Debugger;


final class DatabasePresenter implements IPresenter
{
	// The standalone script executes immediately when loaded. Keep it outside Nette's app scan.
	public const AdminerFile = __DIR__ . '/../../../../private/adminer.php';


	public function __construct(
		private readonly Connection $database,
		private readonly User $user,
		private readonly Session $session,
		private readonly IResponse $httpResponse,
		private readonly LinkGenerator $links,
	) {
	}


	public function run(Request $request): Response
	{
		Debugger::$showBar = false;
		$this->httpResponse->setHeader('Cache-Control', 'private, no-store');
		$this->httpResponse->setHeader('X-Robots-Tag', 'noindex, nofollow');
		$this->httpResponse->setHeader('Referrer-Policy', 'no-referrer');

		if (!$this->user->isLoggedIn()) {
			return new RedirectResponse($this->links->link('Backend:Sign:in'), 303);
		}
		if (!$this->user->isAllowed('administration')) {
			throw new BadRequestException('Přístup je vyhrazen správcům.', 403);
		}
		if (!is_file(self::AdminerFile)) {
			throw new BadRequestException('Adminer není nainstalovaný.', 404);
		}

		if (!isset($_GET['file'])) {
			$dsn = $this->database->getDsn();
			preg_match('~(?:^mysql:|;)\s*host=([^;]+)~i', $dsn, $host);
			preg_match('~(?:^mysql:|;)\s*port=(\d+)~i', $dsn, $port);
			preg_match('~(?:^mysql:|;)\s*unix_socket=([^;]+)~i', $dsn, $socket);
			$server = isset($socket[1])
				? ':' . $socket[1]
				: ($host[1] ?? 'localhost') . (isset($port[1]) ? ':' . $port[1] : '');
			$account = (string) $this->database->fetchField('SELECT USER()');
			define('SKUCHARKOU_ADMINER_DEFAULTS', [
				'server' => $server,
				'username' => substr($account, 0, strrpos($account, '@') ?: strlen($account)),
			]);
			require_once __DIR__ . '/login.php';
		}

		$directory = dirname(__DIR__, 4) . '/temp/adminer/' . (int) $this->user->getId();
		$this->session->close();
		return new CallbackResponse(static function () use ($directory): void {
			// Adminer owns its session and handles its own query parameters and forms.
			$_SESSION = [];
			session_name('adminer_sid');
			FileSystem::createDir($directory, 0700);
			session_save_path($directory);
			// After Nette has started a session, PHP won't read a second session cookie automatically.
			$sid = $_COOKIE['adminer_sid'] ?? null;
			session_id(is_string($sid) && preg_match('~^[a-zA-Z0-9,-]{16,256}$~D', $sid) ? $sid : '');
			require self::AdminerFile;
		});
	}
}
