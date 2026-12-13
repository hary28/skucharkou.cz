<?php declare(strict_types=1);

namespace App\Presentation;

use App\Core\AssetBuildService;
use App\Core\ImageGenerator;
use App\Core\PageSeo;
use App\Model\Recipe\CategoryRepository;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;


abstract class SessionPresenter extends Presenter
{
	private AssetBuildService $assetBuild;
	private CategoryRepository $navigation;


	public function injectNavigation(CategoryRepository $navigation): void
	{
		$this->navigation = $navigation;
	}


	protected function beforeRender(): void
	{
		parent::beforeRender();
		if (str_starts_with($this->getName(), 'Frontend:') || $this->getName() === 'Error:Error4xx') {
			$this->template->menuCategories = $this->navigation->featured();
			$this->template->categoryGroups = $this->navigation->menuGroups();
		}
	}


	protected function afterRender(): void
	{
		parent::afterRender();
		if (str_starts_with($this->getName(), 'Frontend:') || $this->getName() === 'Error:Error4xx') {
			$this->template->seo = PageSeo::create($this, $this->template->getParameters());
		}
	}


	public function injectAssetBuild(AssetBuildService $assetBuild): void
	{
		$this->assetBuild = $assetBuild;
	}


	protected function createTemplate(?string $class = null): \Nette\Application\UI\Template
	{
		$template = parent::createTemplate($class);
		$template->getLatte()->addFilter('imageGenerator', ImageGenerator::getUrlThumb(...));
		$template->getLatte()->addFilter('svg', function (string $icon): string {
			$basePath = rtrim($this->getHttpRequest()->getUrl()->getBasePath(), '/');
			return $basePath . $this->assetBuild->spriteUrl() . ($icon === '' ? '' : '#' . $icon);
		});
		return $template;
	}


	protected function createComponentAssets(): AssetControl
	{
		$basePath = rtrim($this->getHttpRequest()->getUrl()->getBasePath(), '/');
		return new AssetControl($this->assetBuild, $basePath);
	}


	protected function createComponentLogoutForm(): Form
	{
		$form = new Form;
		$form->addSubmit('logout', 'Odhlásit se');
		$form->onSuccess[] = function (): void {
			$this->getUser()->logout(clearIdentity: true);
			$this->afterLogout();
		};
		return $form;
	}


	protected function afterLogout(): void
	{
		$this->redirect(':Frontend:Home:default');
	}
}
