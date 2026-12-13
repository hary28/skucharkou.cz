<?php declare(strict_types=1);

namespace App\Core;

use JSMin\JSMin;
use Nette\Utils\FileSystem;
use RuntimeException;
use ScssPhp\ScssPhp\Compiler as ScssCompiler;
use ScssPhp\ScssPhp\OutputStyle;
use Throwable;
use Tracy\Debugger;
use WebLoader\Compiler;
use WebLoader\FileCollection;


final class AssetBuildService
{
	private readonly string $rootDir;
	private ?string $spriteUrl = null;


	public function __construct()
	{
		$this->rootDir = dirname(__DIR__, 2);
	}


	/** @return array{css: string, js: string} */
	public function urls(string $bundle): array
	{
		if (!in_array($bundle, ['frontend', 'admin'], true)) {
			throw new RuntimeException('Unknown asset bundle.');
		}

		try {
			$this->rebuildIfNeeded($bundle);
		} catch (Throwable $error) {
			Debugger::log($error);
		}

		$urls = [];
		foreach (['css', 'js'] as $type) {
			$path = "/$type/$bundle.min.$type";
			$version = @hash_file('sha256', $this->rootDir . '/www' . $path);
			if ($version === false) {
				throw new RuntimeException("Missing asset $path. Run php _codex/tools/build-assets.php from the project root.");
			}
			$urls[$type] = $path . '?v=' . substr($version, 0, 16);
		}
		return $urls;
	}


	public function spriteUrl(): string
	{
		if ($this->spriteUrl !== null) {
			return $this->spriteUrl;
		}
		try {
			$this->rebuildIfNeeded('sprite');
		} catch (Throwable $error) {
			Debugger::log($error);
		}
		$path = '/assets/sprite.svg';
		$version = @hash_file('sha256', $this->rootDir . '/www' . $path);
		if ($version === false) {
			throw new RuntimeException("Missing asset $path.");
		}
		return $this->spriteUrl = $path . '?v=' . substr($version, 0, 16);
	}


	public function rebuildIfNeeded(?string $bundle = null): void
	{
		if (!$this->staleAssets($bundle)) {
			return;
		}

		$lock = @fopen($this->rootDir . '/temp/asset-build.lock', 'c');
		if ($lock === false) {
			throw new RuntimeException('Cannot open the asset build lock.');
		}
		try {
			if (!flock($lock, LOCK_EX)) {
				throw new RuntimeException('Cannot acquire the asset build lock.');
			}
			foreach ($this->staleAssets($bundle) as [$path, $stamp, $fingerprint, $compile]) {
				FileSystem::writeAtomic($this->rootDir . '/www/' . $path, $compile());
				FileSystem::writeAtomic($stamp, $fingerprint);
			}
		} finally {
			fclose($lock);
		}
	}


	private function staleAssets(?string $bundle): array
	{
		clearstatcache();
		$groups = $this->loadManifest();
		$stale = [];
		foreach ($this->assetJobs($groups, $bundle) as [$name, $path, $sources, $compile]) {
			if ($bundle !== null && $name !== $bundle) {
				continue;
			}
			$fingerprint = $this->fingerprint([...$groups['build'], ...$sources]);
			$stamp = $this->rootDir . '/temp/asset-' . basename($path) . '.sha256';
			if (!is_file($this->rootDir . '/www/' . $path) || @file_get_contents($stamp) !== $fingerprint) {
				$stale[] = [$path, $stamp, $fingerprint, $compile];
			}
		}
		return $stale;
	}


	private function loadManifest(): array
	{
		$manifest = @file_get_contents($this->rootDir . '/config/assets.json');
		$groups = $manifest === false ? null : json_decode($manifest, true);
		if (!is_array($groups)) {
			throw new RuntimeException('Invalid asset manifest.');
		}

		return $groups;
	}


	private function fingerprint(array $paths): string
	{
		$hashes = '';
		foreach ($paths as $path) {
			$hash = @hash_file('sha256', $this->rootDir . '/' . $path);
			if ($hash === false) {
				throw new RuntimeException("Cannot read asset source $path.");
			}
			$hashes .= $path . ':' . $hash;
		}
		return hash('sha256', $hashes);
	}


	private function assetJobs(array $groups, ?string $bundle): array
	{
		$jobs = [];
		if ($bundle === null || $bundle === 'sprite') {
			$sprite = new SvgSprite($this->rootDir);
			$icons = $sprite->sources();
			$jobs[] = ['sprite', 'assets/sprite.svg', ['app/Core/SvgSprite.php', ...$icons], fn() => $sprite->compile($icons)];
		}
		return [
			...$jobs,
			['frontend', 'css/frontend.min.css', $groups['frontendCss'], fn() => $this->css($groups['frontendCss'])],
			['frontend', 'js/frontend.min.js', [...$groups['frontendShared'], ...$groups['frontendHome'], ...$groups['frontendDetail']],
				fn() => $this->frontendJavaScript($groups)],
			['admin', 'css/admin.min.css', [...$groups['adminLibraries'], ...$groups['adminCss']],
				fn() => $this->css($groups['adminLibraries'], false) . "\n" . $this->css($groups['adminCss'])],
			['admin', 'js/admin.min.js', [...$groups['adminTheme'], ...$groups['adminCommon'], ...$groups['adminEditor']],
				fn() => $this->adminJavaScript($groups)],
		];
	}


	private function frontendJavaScript(array $groups): string
	{
		return "(() => {\n" . $this->javascript($groups['frontendShared'])
			. "\nif (document.getElementById('intro')) {\n"
			. $this->javascript($groups['frontendHome']) . "\n}\n"
			. "if (document.querySelector('[data-recipe-detail]')) {\n"
			. $this->javascript($groups['frontendDetail']) . "\n}\n})();\n";
	}


	private function adminJavaScript(array $groups): string
	{
		return $this->javascript($groups['adminTheme'])
			. "\ndocument.addEventListener('DOMContentLoaded', () => {\n"
			. $this->javascript($groups['adminCommon'])
			. "\nif (document.querySelector('.recipe-editor-form')) {\n"
			. $this->javascript($groups['adminEditor']) . "\n}\n});\n";
	}


	private function css(array $paths, bool $minify = true): string
	{
		$compiler = Compiler::createCssCompiler($this->fileCollection($paths), $this->rootDir . '/www/css');
		$compiler->addFileFilter(fn(string $code): string => $this->withoutSourceMap($code));
		if ($minify) {
			$compiler->addFilter(static function (string $code): string {
				$scss = new ScssCompiler;
				$scss->setOutputStyle(OutputStyle::COMPRESSED);
				return $scss->compileString($code)->getCss();
			});
		}
		return $compiler->getContent();
	}


	private function javascript(array $paths): string
	{
		$compiler = Compiler::createJsCompiler($this->fileCollection($paths), $this->rootDir . '/www/js');
		$compiler->addFileFilter(function (string $code, Compiler $compiler, string $path): string {
			$code = $this->withoutSourceMap($code);
			return (basename(dirname($path)) === 'libs' ? $code : JSMin::minify($code)) . "\n;";
		});
		return $compiler->getContent();
	}


	private function fileCollection(array $paths): FileCollection
	{
		$files = new FileCollection($this->rootDir);
		$files->addFiles($paths);
		return $files;
	}


	private function withoutSourceMap(string $code): string
	{
		return preg_replace('~^//[#@] sourceMappingURL=.*$|/\*[#@] sourceMappingURL=[^*]*\*/~m', '', $code);
	}
}
