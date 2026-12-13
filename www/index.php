<?php declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

$bootstrap = new App\Bootstrap;
$container = $bootstrap->bootWebApplication();
$application = $container->getByType(Nette\Application\Application::class);
// Render public 4xx pages in debug mode too, while keeping Tracy for server errors.
$application->error4xxPresenter ??= 'Error:Error4xx';
$application->run();
