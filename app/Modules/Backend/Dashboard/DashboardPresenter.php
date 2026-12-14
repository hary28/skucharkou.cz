<?php declare(strict_types=1);

namespace App\Presentation\Backend\Dashboard;

use App\Model\Recipe\PhotoStorageService;
use App\Model\Recipe\RecipeRepository;
use App\Presentation\Backend\BackendPresenter;
use Nette\Database\Connection;


final class DashboardPresenter extends BackendPresenter
{
	public function __construct(private readonly Connection $database, private readonly RecipeRepository $recipes)
	{
	}


	protected function requiredPermission(): string
	{
		return 'administration';
	}


	public function renderDefault(): void
	{
		if ($this->getUser()->isAllowed('recipeManagement')) {
			$this->template->reviews = $this->recipes->reviewCounts();
			$this->template->articleCount = $this->database->fetchField('SELECT COUNT(*) FROM articles');
			$this->template->pendingIngredients = $this->database->fetchField('SELECT COUNT(*) FROM ingredients WHERE is_approved = 0');
			$this->template->publishedCount = $this->template->reviews['total'] - $this->template->reviews['drafts'];
			$this->template->ingredientCount = $this->database->fetchField('SELECT COUNT(*) FROM ingredients');
			PhotoStorageService::expand('recipes', $this->template->latestRecipes = $this->database->fetchAll('SELECT id, title, image_path, preparation_minutes, view_count, is_published FROM recipes ORDER BY id DESC LIMIT 5'));
		}
		if ($this->getUser()->isAllowed('userManagement')) {
			$this->template->userCount = $this->database->fetchField('SELECT COUNT(*) FROM users');
		}
	}
}
