<?php declare(strict_types=1);

namespace App\Core;

use Nette;
use Nette\Application\Routers\RouteList;


final class RouterFactory
{
	use Nette\StaticClass;

	public static function createRouter(): RouteList
	{
		$router = new RouteList;
		$router->withModule('Backend')
			->addRoute('administrace/prihlaseni', 'Sign:in')
			->addRoute('administrace/uzivatele/novy', 'Users:create')
			->addRoute('administrace/uzivatele/<id \d+>/upravit', 'Users:edit')
			->addRoute('administrace/uzivatele', 'Users:default')
			->addRoute('administrace', 'Users:default');
		$router->withModule('Frontend')
			->addRoute('<presenter>/<action>[/<id>]', 'Home:default');
		return $router;
	}
}
