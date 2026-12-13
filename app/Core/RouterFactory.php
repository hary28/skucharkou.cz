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
		$router->withModule('Api')
			->addRoute('.well-known/oauth-protected-resource/api/mcp', 'OAuth:resource')
			->addRoute('.well-known/oauth-protected-resource', 'OAuth:resource')
			->addRoute('.well-known/oauth-authorization-server', 'OAuth:metadata')
			->addRoute('oauth/register', 'OAuth:register')
			->addRoute('oauth/authorize', 'OAuth:authorize')
			->addRoute('oauth/token', 'OAuth:token')
			->addRoute('api/mcp', 'Recipes:mcp')
			->addRoute('api/v1/imports', 'Recipes:imports')
			->addRoute('api/v1/catalog', 'Recipes:catalog')
			->addRoute('api/v1/ingredients', 'Recipes:ingredients')
			->addRoute('api/v1/recipes/<id \d+>', 'Recipes:recipe')
			->addRoute('api/v1/recipes', 'Recipes:recipes');
		$router->withModule('Adminer')
			->addRoute('admin/adminer', 'Database:default')
			->addRoute('database.php', 'Database:default');
		$router->withModule('Backend')
			->addRoute('admin/clanky', 'Articles:default')
			->addRoute('admin/clanky/novy', 'Articles:create')
			->addRoute('admin/clanky/<id \d+>/upravit', 'Articles:edit')
			->addRoute('admin/clanky/<id \d+>/smazat', 'Articles:delete')
			->addRoute('admin/chatgpt/povolit', 'Connect:approve')
			->addRoute('admin/chatgpt', 'Connect:default')
			->addRoute('admin/prihlaseni', 'Sign:in')
			->addRoute('admin/hledat/vysledky', 'Search:results')
			->addRoute('admin/hledat', 'Search:default')
			->addRoute('admin/ciselniky/jednotky/nova', 'Units:create')
			->addRoute('admin/ciselniky/jednotky/upravit', 'Units:edit')
			->addRoute('admin/ciselniky/jednotky/smazat', 'Units:delete')
			->addRoute('admin/ciselniky/jednotky', 'Units:default')
			->addRoute('admin/ciselniky/kategorie/nova', 'Categories:create')
			->addRoute('admin/ciselniky/kategorie/<id \d+>/upravit', 'Categories:edit')
			->addRoute('admin/ciselniky/kategorie/<id \d+>/smazat', 'Categories:delete')
			->addRoute('admin/ciselniky/kategorie', 'Categories:default')
			->addRoute('admin/ciselniky', 'Catalogs:default')
			->addRoute('admin/suroviny/nova', 'Ingredients:create')
			->addRoute('admin/suroviny/<id \d+>/upravit', 'Ingredients:edit')
			->addRoute('admin/suroviny/<id \d+>/smazat', 'Ingredients:delete')
			->addRoute('admin/suroviny', 'Ingredients:default')
			->addRoute('admin/import-receptu/<id \d+>', 'Imports:detail')
			->addRoute('admin/import-receptu', 'Imports:default')
			->addRoute('admin/revize-receptu/<id \d+>', 'Revisions:detail')
			->addRoute('admin/revize-receptu', 'Revisions:default')
			->addRoute('admin/recepty/novy', 'Recipes:create')
			->addRoute('admin/recepty/<id \d+>/upravit', 'Recipes:edit')
			->addRoute('admin/recepty/<id \d+>/smazat', 'Recipes:delete')
			->addRoute('admin/recepty', 'Recipes:default')
			->addRoute('admin/uzivatele/novy', 'Users:create')
			->addRoute('admin/uzivatele/<id \d+>/upravit', 'Users:edit')
			->addRoute('admin/uzivatele', 'Users:default')
			->addRoute('admin', 'Dashboard:default');
		$router->withModule('Frontend')
			->addRoute('index.php', 'Home:default', oneWay: true)
			->addRoute('sitemap.xml', 'Sitemap:default')
			->addRoute('zasady-cookies', 'Home:cookies')
			->addRoute('inspirace/<slug [a-z0-9-]+>', 'Catalog:inspiration')
			->addRoute('nejnovejsi-recepty', 'Catalog:latest')
			->addRoute('suroviny', 'Catalog:ingredients')
			->addRoute('surovina/<slug [a-z0-9-]+>-<id \d+>', 'Catalog:ingredient')
			->addRoute('surovina/<id \d+>', 'Catalog:ingredient')
			->addRoute('kategorie/<slug [a-z0-9-]+>', 'Catalog:category')
			->addRoute('prihlaseni', 'Sign:in')
			->addRoute('oblibene', 'Home:favorites')
			->addRoute('recepty', 'Catalog:all')
			->addRoute('hledat', 'Catalog:search')
			->addRoute('clanky', 'Article:default')
			->addRoute('clanek/<slug [a-z0-9-]+>-<id \d+>', 'Article:detail')
			->addRoute('hledat/navrhy', 'Home:suggestions')
			->addRoute('recepty/lednice/suroviny', 'Home:pantryOptions')
			->addRoute('co-mam-v-lednici', 'Catalog:pantry')
			->addRoute('tipy-pro-vas', 'Catalog:tips')
			->addRoute('recepty/pruvodce', 'Home:guide')
			->addRoute('recepty/vyber', 'Home:recipeCards')
			->addRoute('nahodny-recept', 'Home:randomRecipe')
			->addRoute('recepty/oblibene', 'Recipe:favorite')
			->addRoute('recept/<slug [a-z0-9-]+>', 'Recipe:detail')
			->addRoute('<presenter>/<action>[/<id>]', 'Home:default');
		return $router;
	}
}
