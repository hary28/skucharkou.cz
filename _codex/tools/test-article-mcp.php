<?php declare(strict_types=1);

use App\Model\Recipe\ArticleManagementService;
use App\Model\Recipe\ArticleRepository;
use App\Model\Recipe\McpOAuthService as OAuth;
use App\Model\Recipe\RecipeImportService;
use App\Presentation\Api\Recipes\RecipeMcpServer;
use Nette\Database\Connection;
use Tester\Assert;

if (PHP_SAPI !== 'cli') {
	exit(1);
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$container = (new App\Bootstrap)->bootWebApplication();
$db = $container->getByType(Connection::class);
$oauth = $container->getByType(OAuth::class);
$public = $container->getByType(ArticleRepository::class);
$articles = $container->getByType(ArticleManagementService::class);
$recipes = $container->getByType(RecipeImportService::class);

// All writes below use connection-local temporary tables, never the application's rows.
foreach (['ingredients', 'ingredient_aliases', 'nutrition_weights', 'articles', 'article_paths', 'article_recipes', 'article_tags', 'article_daily_views', 'article_related', 'mcp_clients', 'mcp_grants', 'mcp_used_refresh'] as $table) {
	$db->query("CREATE TEMPORARY TABLE test_$table LIKE $table");
	$db->query("ALTER TABLE test_$table RENAME TO $table");
}
$db->query('CREATE TEMPORARY TABLE recipes (id INT PRIMARY KEY, slug VARCHAR(160), image_path VARCHAR(255), is_published INT, title VARCHAR(200), preparation_minutes INT, difficulty VARCHAR(10))');
$db->query("INSERT INTO recipes VALUES (7, 'kolac', 'kolac-123456789abc.webp', 1, 'Koláč', 20, NULL), (8, 'chleb', NULL, 0, 'Chléb', 60, NULL)");
$db->query('CREATE TEMPORARY TABLE users (id INT PRIMARY KEY, session_version INT, is_active INT, role VARCHAR(16))');
$db->query("INSERT INTO users VALUES (1, 1, 1, 'admin')");

$client = $oauth->register(['redirect_uris' => [OAuth::Callback], 'token_endpoint_auth_method' => 'none'], '127.0.0.1');
$authorize = function (string $scope, string $redirect = OAuth::Callback, ?string $tokenRedirect = null) use ($client, $oauth): array {
	$verifier = bin2hex(random_bytes(32));
	$request = $oauth->authorization([
		'client_id' => $client['client_id'], 'scope' => $scope, 'redirect_uri' => $redirect,
		'response_type' => 'code', 'resource' => OAuth::Resource, 'code_challenge_method' => 'S256',
		'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
	]);
	$exchange = [
		'grant_type' => 'authorization_code', 'code' => $oauth->approve($request, 1, 1),
		'client_id' => $client['client_id'], 'resource' => OAuth::Resource,
		'redirect_uri' => $tokenRedirect ?? $request['redirect_uri'], 'code_verifier' => $verifier,
	];
	if ($redirect !== OAuth::Callback) {
		Assert::same(OAuth::Callback . '?windowId=1&state=a%26b', OAuth::redirectUrl($request, ['state' => 'a&b']));
		Assert::exception(fn() => $oauth->exchange(['redirect_uri' => OAuth::Callback] + $exchange, null),
			DomainException::class, 'invalid_grant');
	}
	$tokens = $oauth->exchange($exchange, null);
	Assert::same($scope, $tokens['scope']);
	Assert::same(86400, $tokens['expires_in']);
	return $tokens;
};

$refresh = static fn(array $pair, array $extra = []) => $oauth->exchange($extra + [
	'grant_type' => 'refresh_token', 'refresh_token' => $pair['refresh_token'], 'client_id' => $client['client_id'],
], null);

parse_str('redirect_uri=' . OAuth::Callback . '%253FwindowId%253D1', $ide);
$authorize('articles recipes', $ide['redirect_uri']);
$authorize('articles recipes', $ide['redirect_uri'], OAuth::Callback . '%253FwindowId%253D1');
$authorize('articles recipes', $ide['redirect_uri'], rawurlencode($ide['redirect_uri']));
foreach (['?windowId=2', '%253FwindowId%253D1%2526next%253Dx', '%253FwindowId%253D1%2523fragment'] as $suffix) {
	Assert::exception(fn() => $authorize('recipes', $ide['redirect_uri'], OAuth::Callback . $suffix),
		DomainException::class, 'invalid_grant');
}
foreach (['?windowId=1&next=x', '%3FwindowId%3D1%26next%3Dx', '#fragment', '/other'] as $suffix) {
	Assert::exception(fn() => $authorize('recipes', OAuth::Callback . $suffix), DomainException::class, 'invalid_request');
}
$first = $authorize('recipes offline_access');
$second = $authorize('articles');
Assert::same([], $oauth->bearerScopes(''));
Assert::same([], $oauth->bearerScopes('Bearer malformed'));
Assert::same(['recipes'], $oauth->bearerScopes('Bearer ' . $first['access_token']));
$remaining = $db->fetchField('SELECT access_until FROM mcp_grants WHERE access_hash = ?', hash('sha256', $first['access_token'])) - time();
Assert::true($remaining > 86340 && $remaining <= 86400);
$db->query('UPDATE users SET session_version = 2 WHERE id = 1');
Assert::same([], $oauth->accessScopes($first['access_token']));
$db->query('UPDATE users SET session_version = 1 WHERE id = 1');
Assert::same(['recipes'], $oauth->accessScopes($first['access_token']));
$db->query('UPDATE mcp_grants SET access_until = ?, expires = ? WHERE access_hash = ?',
	time() - 1, time() + 120, hash('sha256', $first['access_token']));
Assert::same([], $oauth->accessScopes($first['access_token']));
Assert::exception(fn() => $refresh($first, ['scope' => 'articles']), DomainException::class, 'invalid_scope');
$now = time();
$next = $refresh($first, ['scope' => 'offline_access recipes']);
Assert::same(86400, $next['expires_in']);
Assert::true($db->fetchField('SELECT access_until FROM mcp_grants WHERE access_hash = ?', hash('sha256', $next['access_token'])) >= $now + 86400);
Assert::true($next['refresh_token'] !== $first['refresh_token']);
Assert::same(['recipes'], $oauth->accessScopes($next['access_token']));
$expiry = $db->fetchField('SELECT expires FROM mcp_grants WHERE refresh_hash = ?', hash('sha256', $next['refresh_token']));
Assert::true($expiry >= $now + 90 * 86400 && $expiry <= time() + 90 * 86400);
Assert::exception(fn() => $refresh($first), DomainException::class, 'invalid_grant');
Assert::same([], $oauth->accessScopes($next['access_token']));
Assert::exception(fn() => $refresh($next), DomainException::class, 'invalid_grant');
Assert::same(['articles'], $oauth->accessScopes($second['access_token']));
$third = $refresh($second);
Assert::same(['articles'], $oauth->accessScopes($third['access_token']));
$db->query('UPDATE mcp_grants SET expires = ? WHERE refresh_hash = ?', time() - 1, hash('sha256', $third['refresh_token']));
Assert::same([], $oauth->accessScopes($third['access_token']));
Assert::exception(fn() => $refresh($third), DomainException::class, 'invalid_grant');

$connect = function (string $scope) use ($authorize, $refresh, $oauth, $recipes, $articles): RecipeMcpServer {
	$tokens = $authorize($scope);
	$renewed = $refresh($tokens);
	Assert::same($scope, $renewed['scope']);
	Assert::same([], $oauth->accessScopes($tokens['access_token']));
	return new RecipeMcpServer($recipes, $articles, $oauth->accessScopes($renewed['access_token']));
};
$call = static fn(RecipeMcpServer $server, string $name, array $args = []) => $server->handle((object) [
	'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
	'params' => (object) ['name' => $name, 'arguments' => (object) $args],
]);
$tools = static fn(RecipeMcpServer $server) => array_column($server->handle((object) [
	'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list',
])['result']['tools'], null, 'name');

$legacy = $connect('offline_access recipes');
$only = $connect('articles');
Assert::exception(fn() => $connect('offline_access'), DomainException::class, 'invalid_scope');
$server = $connect('recipes articles offline_access');
$catalog = $tools($server);
Assert::count(16, $catalog);
Assert::same(array_keys($catalog), array_keys($tools($legacy)));
Assert::same(array_keys($catalog), array_keys($tools($only)));
$articleNames = ['list_articles', 'get_article', 'create_article', 'update_article', 'delete_article'];
Assert::same([], array_diff($articleNames, array_keys($catalog)));
foreach ($catalog as $name => $tool) {
	$isArticle = in_array($name, $articleNames, true);
	$scope = $isArticle ? 'articles' : 'recipes';
	Assert::same([['type' => 'oauth2', 'scopes' => [$scope]]], $tool['securitySchemes']);
	Assert::same($tool['securitySchemes'], $tool['_meta']['securitySchemes']);
	$denied = $call($isArticle ? $legacy : $only, $name)['result'];
	Assert::true($denied['isError']);
	Assert::false(isset($denied['structuredContent']));
	$challenge = $denied['_meta']['mcp/www_authenticate'][0];
	Assert::contains('error="insufficient_scope"', $challenge);
	Assert::contains('error_description="', $challenge);
	Assert::contains('scope="recipes articles"', $challenge);
	Assert::contains('resource_metadata="' . OAuth::Issuer . '/.well-known/oauth-protected-resource/api/mcp"', $challenge);
}
Assert::same(-32602, $call($legacy, 'unknown_tool')['error']['code']);
$blocked = $call($legacy, 'create_article', ['title' => 'Nepovolený článek', 'body' => 'Text'])['result'];
Assert::true($blocked['isError']);
Assert::same([], $call($only, 'list_articles')['result']['structuredContent']['items']);
$run = static function (string $tool, array $args = []) use ($server, $call): array {
	$response = $call($server, $tool, $args);
	if (isset($response['error'])) {
		throw new RuntimeException($tool . ' ' . $response['error']['message']);
	}
	Assert::false($response['result']['isError']);
	return $response['result']['structuredContent'];
};
$nutrition = [
	'grams_per_piece' => 58.125,
	'protein_per_100g' => 12.35, 'fat_per_100g' => 0.0, 'carbs_per_100g' => 40.5,
	'fiber_per_100g' => 3.2, 'macro_source' => 'Etiketa', 'kcal_per_100g' => 218.0, 'nutrition_source' => 'Obal',
];
foreach (['create_ingredient', 'update_ingredient'] as $tool) {
	Assert::same([], array_diff_key($nutrition, (array) $catalog[$tool]['inputSchema']['properties']));
}
$ingredient = $run('create_ingredient', ['name' => 'Test živin'] + $nutrition);
Assert::equal($nutrition, array_intersect_key($ingredient, $nutrition));
$change = ['fiber_per_100g' => 4.25, 'macro_source' => 'Nová etiketa'];
$updated = $run('update_ingredient', ['id' => $ingredient['id']] + $change);
Assert::equal($change + $nutrition, array_intersect_key($updated, $nutrition));
Assert::false($updated['approved']);
$piece = ['id' => $ingredient['id']];
Assert::same(60.0, $run('update_ingredient', $piece + ['grams_per_piece' => 60])['grams_per_piece']);
Assert::true($call($server, 'update_ingredient', $piece + ['grams_per_piece' => -1])['result']['isError']);
Assert::same(60.0, $run('list_ingredients')['items'][0]['grams_per_piece']);
Assert::null($run('update_ingredient', $piece + ['grams_per_piece' => null])['grams_per_piece']);

$draft = $run('create_article', ['title' => 'Pečení', 'body' => "Těsto\nNáplň", 'recipe_slug' => 'kolac']);
$id = ['id' => $draft['id']];
Assert::false($draft['published']);
Assert::true($call($legacy, 'get_article', $id)['result']['isError']);
Assert::true($call($legacy, 'update_article', $id + ['published' => true])['result']['isError']);
Assert::true($call($legacy, 'delete_article', $id + ['dry_run' => false])['result']['isError']);
Assert::same($draft, $call($only, 'get_article', $id)['result']['structuredContent']);
Assert::same(7, $draft['recipe_id']);
Assert::null($public->find($draft['id']));
$second = $run('create_article', ['title' => 'Chléb', 'body' => 'Kvásek', 'published' => true, 'recipe_id' => 8]);
Assert::null($public->find($second['id'])->recipe_slug);
Assert::same($draft['id'], $run('list_articles', ['limit' => 1])['nextAfter']);
Assert::same($second['id'], $run('list_articles', ['after' => $draft['id']])['items'][0]['id']);
Assert::count(1, $run('list_articles', ['published' => false, 'q' => 'kolac Náplň'])['items']);
Assert::count(1, $run('list_articles', ['published' => true])['items']);
foreach ([[], ['title' => ' '], ['body' => null], ['published' => 1], ['recipe_id' => 99], ['recipe_slug' => 'chybi'], ['recipe_id' => 7, 'recipe_slug' => null]] as $invalid) {
	Assert::true($call($server, 'update_article', $id + $invalid)['result']['isError']);
}
Assert::same($draft, $run('get_article', $id));
$live = $run('update_article', $id + ['published' => true, 'title' => 'Sladké pečení']);
Assert::same('/clanek/peceni', $live['path']);
Assert::same($draft['body'], $live['body']);
Assert::same('data/recipes/0/7/kolac-123456789abc.webp', $public->find($id['id'])->image_path);
$run('update_article', $id + ['body' => 'Nový text', 'recipe_id' => null]);
$updated = $public->find($id['id']);
Assert::same('Nový text', $updated->body);
Assert::null($updated->recipe_slug);
$run('update_article', $id + ['published' => false, 'recipe_id' => 7]);
Assert::null($public->find($draft['id']));
Assert::false($run('delete_article', $id)['deleted']);
Assert::true($call($server, 'delete_article', $id + ['dry_run' => 'false'])['result']['isError']);
Assert::same(7, $run('get_article', $id)['recipe_id']);
Assert::true($run('delete_article', $id + ['dry_run' => false])['deleted']);
Assert::true($call($server, 'get_article', $id)['result']['isError']);
Assert::same(2, (int) $db->fetchField('SELECT COUNT(*) FROM recipes'));
$rich = $run('create_article', [
	'title' => 'Těsto', 'slug' => 'peceme-doma', 'published' => true,
	'perex_html' => '<p>Pečeme <strong>spolu</strong>.</p>',
	'body_html' => '<h2>Postup</h2><p>Promíchejte.</p><script>nepatří do textu</script>',
	'recipe_ids' => [8, 7], 'image_alt' => 'Talíř s lívanci',
	'photo_base64' => base64_encode(file_get_contents(__DIR__ . '/../../www/assets/frontend/1.jpg')),
]);
$richId = ['id' => $rich['id']];
Assert::same('/clanek/peceme-doma', $rich['path']);
Assert::same([8, 7], $rich['recipe_ids']);
Assert::same([7], array_column($public->recommendations($rich['id']), 'id'));
Assert::same('<p>Pečeme <strong>spolu</strong>.</p>', $rich['perex_html']);
Assert::same('<h2>Postup</h2><p>Promíchejte.</p>', $rich['body_html']);
Assert::same("Postup\nPromíchejte.", $rich['body']);
Assert::same($rich['image_path'], $public->find($rich['id'])->image_path);
Assert::same(basename($rich['image_path']), $db->fetchField('SELECT image_path FROM articles WHERE id = ?', $rich['id']));
$file = __DIR__ . '/../../www/' . $rich['image_path'];
Assert::true(is_file($file));
foreach ([['slug' => 'špatná URL'], ['recipe_ids' => [7, 7]], ['recipe_ids' => [8, 99]], ['recipe_ids' => null],
	['recipe_ids' => [7], 'recipe_id' => 7], ['body_html' => '<p><br></p>'], ['photo_base64' => 'invalid']] as $invalid) {
	Assert::true($call($server, 'update_article', $richId + $invalid)['result']['isError']);
}
Assert::same($rich, $run('get_article', $richId));
$changed = $run('update_article', $richId + ['title' => 'Těsto na lívance', 'remove_photo' => true, 'recipe_ids' => [7, 8]]);
Assert::same($rich['path'], $changed['path']);
Assert::same([7, 8], $changed['recipe_ids']);
Assert::same('data/recipes/0/7/kolac-123456789abc.webp', $public->find($rich['id'])->image_path);
Assert::false(is_file($file));
$cleared = $run('update_article', $richId + ['recipe_ids' => [], 'perex_html' => '', 'body' => 'Nový text']);
Assert::same([], $cleared['recipe_ids']);
Assert::same('Nový text', $cleared['body_html']);
Assert::null($public->find($rich['id'])->image_path);
$future = ArticleRepository::localDate(time())->modify('+2 days')->format('Y-m-d\TH:i');
$scheduled = $run('update_article', $richId + [
	'published' => true, 'publish_at' => $future, 'tags' => ['Pečení', 'Tipy'],
	'body_html' => '<p>Postup</p><img alt="Lívance" src="data:image/jpeg;base64,' . base64_encode(file_get_contents(__DIR__ . '/../../www/assets/frontend/1.jpg')) . '">',
]);
Assert::same('scheduled', $scheduled['status']);
Assert::same($future, $scheduled['publish_at']);
Assert::null($scheduled['path']);
Assert::null($public->find($rich['id']));
Assert::same(0, $public->count('peceni'));
Assert::same(['Pečení', 'Tipy'], $scheduled['tags']);
Assert::count(1, $run('list_articles', ['tag' => 'Pečení'])['items']);
Assert::contains('src="/data/article-inline/', $scheduled['body_html']);
Assert::notContains('base64', $scheduled['body_html']);
$inline = App\Model\Recipe\ArticleImages::paths($scheduled['body_html'], $rich['id']);
Assert::count(1, $inline);
$inlineFile = __DIR__ . '/../../www/' . $inline[0];
Assert::true(is_file($inlineFile));
$otherId = ['id' => $second['id']];
$run('update_article', $otherId + ['tags' => ['Pečení']]);
Assert::count(0, $public->related($second['id']));
$run('update_article', $richId + ['publish_at' => null, 'body_html' => $scheduled['body_html']]);
Assert::same(2, $public->count('peceni'));
Assert::same([$rich['id']], array_column($public->related($second['id']), 'id'));
$linked = $run('update_article', $otherId + ['tags' => [], 'related_ids' => [$rich['id']]]);
Assert::same([$rich['id']], $linked['related_ids']);
Assert::same([$rich['id']], array_column($public->related($second['id']), 'id'));
$public->recordView($rich['id']);
$public->recordView($rich['id']);
$stats = $run('get_article', $richId);
Assert::same(2, $stats['views']);
Assert::same(2, $stats['views_30_days']);
Assert::same($rich['id'], $public->page(20, 0, true, '', 'recent')[0]->id);
foreach ([['publish_at' => '2027-02-29T15:00'], ['related_ids' => [$rich['id']]], ['tags' => [false]], ['body_html' => '<p>Test</p><img src="https://example.test/x.jpg">']] as $invalid) {
	Assert::true($call($server, 'update_article', $richId + $invalid)['result']['isError']);
}
$run('update_article', $richId + ['body' => 'Nový text']);
Assert::false(is_file($inlineFile));
$seo = $run('create_article', [
	'title' => 'Nadpis', 'body' => 'Text', 'seo_title' => 'Titulek', 'meta_description' => 'Popis',
	'author_name' => 'Jana', 'author_url' => 'https://example.test/autor', 'author_bio' => 'Peču.',
	'share_photo_base64' => base64_encode(file_get_contents(__DIR__ . '/../../www/assets/frontend/1.jpg')),
]);
$seoId = ['id' => $seo['id']];
Assert::same('Titulek', $seo['seo_title']);
Assert::same('Jana', $seo['author_name']);
Assert::same(basename($seo['share_path']), $db->fetchField('SELECT share_path FROM articles WHERE id = ?', $seo['id']));
$shareFile = __DIR__ . '/../../www/' . $seo['share_path'];
Assert::same([1200, 630], array_slice(getimagesize($shareFile), 0, 2));
Assert::null($run('update_article', $seoId + ['seo_title' => 'Nový titulek', 'body' => 'Text'])['modified_at']);
Assert::true($call($server, 'update_article', $seoId + ['author_url' => 'http://example.test'])['result']['isError']);
Assert::true($call($server, 'update_article', $seoId + ['share_photo_base64' => 'invalid'])['result']['isError']);
Assert::notNull($run('update_article', $seoId + ['body' => 'Nová verze'])['modified_at']);
$run('delete_article', $seoId + ['dry_run' => false]);
Assert::false(is_file($shareFile));
$firstSlug = $run('create_article', ['title' => 'Zkouška adresy', 'body' => 'Text', 'published' => true]);
$nextSlug = $run('create_article', ['title' => 'Zkouška adresy', 'body' => 'Text']);
Assert::same('zkouska-adresy-2', $nextSlug['slug']);
Assert::null($public->findBySlug($nextSlug['slug']));
$run('update_article', ['id' => $firstSlug['id'], 'slug' => 'nova-adresa-2026']);
Assert::same('nova-adresa-2026', $public->findBySlug('zkouska-adresy')->slug);
foreach (['zkouska-adresy', 'nova-adresa-2026'] as $used) {
	Assert::true($call($server, 'update_article', ['id' => $nextSlug['id'], 'slug' => $used])['result']['isError']);
}
echo "Article MCP OK\n";
