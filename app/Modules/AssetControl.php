<?php declare(strict_types=1);

namespace App\Presentation;

use App\Core\AssetBuildService;
use Nette\Application\UI\Control;
use Nette\Utils\Html;


final class AssetControl extends Control
{
	public function __construct(private readonly AssetBuildService $assets, private readonly string $basePath)
	{
	}


	public function render(string $bundle): void
	{
		$urls = $this->assets->urls($bundle);
		echo Html::el('script', ['src' => $this->basePath . $urls['js'], 'defer' => $bundle === 'frontend']);
		echo Html::el('link', ['rel' => 'stylesheet', 'href' => $this->basePath . $urls['css']]);
	}
}
