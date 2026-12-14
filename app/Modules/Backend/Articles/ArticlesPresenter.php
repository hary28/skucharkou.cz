<?php declare(strict_types=1);

namespace App\Presentation\Backend\Articles;

use App\Model\Admin\AdminSearchService;
use App\Model\Recipe\PhotoStorageService;
use App\Model\Recipe\ArticleImages;
use App\Model\Recipe\ArticleManagementService;
use App\Model\Recipe\ArticleRepository;
use App\Model\Recipe\RecipeText;
use App\Presentation\Backend\AdminForm;
use App\Presentation\Backend\BackendPresenter;
use Nette\Application\UI\Form;
use Nette\Database\Connection;
use Nette\Forms\Helpers;
use Nette\Utils\Strings;


final class ArticlesPresenter extends BackendPresenter
{
	private ?array $article = null;


	public function __construct(
		private readonly Connection $database,
		private readonly ArticleRepository $articles,
		private readonly ArticleManagementService $management,
		private readonly AdminSearchService $search,
	) {
	}


	protected function requiredPermission(): string
	{
		return 'recipeManagement';
	}


	public function renderDefault(int $page = 1, string $sort = 'newest'): void
	{
		$this->template->sort = $sort;
		$pager = $this->paginate($page, (int) $this->database->fetchField('SELECT COUNT(*) FROM articles'));
		$this->template->articles = $this->articles->page($pager->getItemsPerPage(), $pager->getOffset(), includeDrafts: true, sort: $sort);
	}


	public function handleRecipeSearch(string $q = ''): void
	{
		$q = Strings::truncate(Strings::trim($q), 120, '');
		$items = $q === ''
			? $this->database->fetchAll("SELECT id, title, IF(is_published = 1, 'Publikováno', 'Koncept') AS detail
				FROM recipes ORDER BY is_published DESC, id DESC LIMIT 65")
			: $this->search->find('recipes', $q, 65);
		$images = $items ? $this->database->fetchPairs('SELECT id, image_path FROM recipes WHERE is_published = 1 AND id IN (?)', array_column($items, 'id')) : [];
		$this->sendJson(array_map(static function ($item) use ($images) {
			$item = (array) $item;
			return $item + ['image' => PhotoStorageService::path('recipes', (int) $item['id'], $images[$item['id']] ?? null)];
		}, $items));
	}


	public function handleArticleSearch(string $q = ''): void
	{
		$q = Strings::truncate(Strings::trim($q), 120, '');
		$terms = array_slice(preg_split('~\s+~u', $q, flags: PREG_SPLIT_NO_EMPTY), 0, 8);
		$where = str_repeat(" AND LOCATE(?, CONCAT_WS(' ', a.title, a.slug) COLLATE utf8mb4_unicode_ci) > 0", count($terms));
		$order = $q === '' ? 'a.id DESC' : 'a.title, a.id';
		$this->sendJson($this->database->fetchAll(
			"SELECT a.id, a.title, IF(" . ArticleRepository::Visible . ", 'Publikováno', 'Neveřejné') AS detail
			 FROM articles a WHERE a.id <> ? $where ORDER BY $order LIMIT 27",
			$this->article['id'] ?? 0, ...$terms,
		));
	}


	public function actionCreate(): void
	{
		$this->setView('form');
		$this->template->article = null;
		$this->template->heading = 'Nový článek';
	}


	public function actionEdit(int $id): void
	{
		try {
			$this->article = $this->management->detail($id);
		} catch (\DomainException) {
			$this->error();
		}
		$this->setView('form');
		$this->template->article = $this->article;
		$this->template->heading = 'Upravit článek';
	}


	public function actionDelete(int $id): void
	{
		$this->actionEdit($id);
		$this->template->heading = 'Smazat článek „' . $this->article['title'] . '“?';
	}


	protected function createComponentArticleForm(): Form
	{
		$form = new AdminForm;
		$form->addProtection('Platnost formuláře vypršela. Otevřete jej znovu.');
		if ($this->getAction() === 'delete' && $this->article) {
			$form->addSubmit('delete', 'Smazat článek')->renderAsButton();
			$form->onSuccess[] = function (): void {
				$this->management->delete($this->article['id'], dryRun: false);
				$this->flashMessage('Článek byl smazán.');
				$this->redirect('default');
			};
			return $form;
		}

		$form->addText('title', 'Nadpis článku')->setRequired('Zadejte nadpis článku.')->setMaxLength(200);
		$form->addText('slug', 'Adresa článku (slug)')->setMaxLength(160)
			->addRule(Form::Pattern, 'Použijte malá písmena bez diakritiky, číslice a pomlčky.', '[a-z0-9]+(?:-[a-z0-9]+)*');
		$perex = $form->addTextArea('perex_html', 'Perex', null, 3);
		$body = $form->addTextArea('body_html', 'Text článku', null, 12)->setRequired('Zadejte text článku.');
		$form->addUpload('photo', 'Hlavní obrázek')
			->setHtmlAttribute('accept', 'image/jpeg,image/png,image/webp')
			->addRule(Form::MimeType, 'Vyberte obrázek JPG, PNG nebo WebP.', ['image/jpeg', 'image/png', 'image/webp'])
			->addRule(Form::MaxFileSize, 'Obrázek je příliš velký.', min(5 * 1024 * 1024, Helpers::iniGetSize('upload_max_filesize')));
		$form->addUpload('share_photo', 'Obrázek pro sdílení')
			->setHtmlAttribute('accept', 'image/jpeg,image/png,image/webp')
			->addRule(Form::MimeType, 'Vyberte obrázek JPG, PNG nebo WebP.', ['image/jpeg', 'image/png', 'image/webp'])
			->addRule(Form::MaxFileSize, 'Obrázek je příliš velký.', min(5 * 1024 * 1024, Helpers::iniGetSize('upload_max_filesize')));
		$form->addCheckbox('remove_share_photo', 'Odstranit obrázek pro sdílení');
		$form->addText('share_alt', 'Popis obrázku pro sdílení')->setMaxLength(255);
		$form->addText('seo_title', 'SEO titulek')->setMaxLength(200);
		$form->addTextArea('meta_description', 'Meta description', null, 3)->setMaxLength(320);
		$form->addText('author_name', 'Jméno autora')->setMaxLength(120);
		$form->addText('author_url', 'Odkaz na profil autora')->setMaxLength(500);
		$form->addTextArea('author_bio', 'Medailonek autora', null, 3)->setMaxLength(1000);
		$form->addText('image_alt', 'Alternativní text obrázku')->setMaxLength(255);
		$form->addCheckbox('remove_photo', 'Odstranit vlastní obrázek');
		$form->addHidden('draft_token', bin2hex(random_bytes(16)));
		$form->addHidden('recipe_ids', json_encode($this->article['recipe_ids'] ?? [], JSON_THROW_ON_ERROR));
		$form->addHidden('related_ids', json_encode($this->article['related_ids'] ?? [], JSON_THROW_ON_ERROR));
		$form->addText('tags', 'Štítky')->setMaxLength(1240);
		$form->addText('publish_at', 'Datum a čas vydání')->setHtmlType('datetime-local');
		$form->addCheckbox('published', 'Zveřejnit');
		$form->addSaveButton($this->article ? 'Uložit změny' : 'Vytvořit článek', !$this->article);
		if ($this->article) {
			$form['tags']->setDefaultValue(implode(', ', $this->article['tags']));
			$form['publish_at']->setDefaultValue($this->article['publish_at'] ?? '');
			$form->setDefaults(array_intersect_key($this->article, array_flip(['title', 'slug', 'body_html', 'perex_html', 'image_alt', 'published', 'seo_title', 'meta_description', 'share_alt', 'author_name', 'author_bio', 'author_url'])));
		}
		$form->onRender[] = function (Form $form) use ($perex, $body): void {
			$perex->setHtmlAttribute('data-rich-html', RecipeText::sanitize($perex->getValue()));
			try {
				$body->setHtmlAttribute('data-rich-html', ArticleImages::editorHtml($body->getValue()));
			} catch (\InvalidArgumentException $error) {
				$form->addError($error->getMessage());
			}
			$ids = json_decode($form['recipe_ids']->getValue(), true, 3);
			$ids = is_array($ids) ? array_slice(array_filter($ids, 'is_int'), 0, 50) : [];
			$rows = $ids ? PhotoStorageService::expand('recipes', $this->database->fetchAll('SELECT id, title, is_published, image_path FROM recipes WHERE id IN (?)', array_values($ids))) : [];
			$byId = array_column($rows, null, 'id');
			$items = [];
			foreach ($ids as $id) {
				if (isset($byId[$id])) {
					$items[] = ['id' => $id, 'title' => $byId[$id]->title, 'image' => $byId[$id]->is_published ? $byId[$id]->image_path : null, 'detail' => $byId[$id]->is_published ? 'Publikováno' : 'Koncept'];
				}
			}
			$form['recipe_ids']->setHtmlAttribute('data-selected', json_encode($items, JSON_THROW_ON_ERROR));
			$ids = json_decode($form['related_ids']->getValue(), true, 3);
			$ids = is_array($ids) ? array_slice(array_filter($ids, 'is_int'), 0, 12) : [];
			$rows = $ids ? $this->database->fetchAll("SELECT a.id, a.title, IF(" . ArticleRepository::Visible
				. ", 'Publikováno', 'Neveřejné') AS detail FROM articles a WHERE a.id IN (?)", array_values($ids)) : [];
			$byId = array_column($rows, null, 'id');
			$items = array_map(static fn($id) => $byId[$id], array_values(array_intersect($ids, array_keys($byId))));
			$form['related_ids']->setHtmlAttribute('data-selected', json_encode($items, JSON_THROW_ON_ERROR));
		};
		$form->onSuccess[] = function (Form $form, array $values): void {
			if (!in_array($this->getAction(), ['create', 'edit'], true)) {
				$this->error();
			}
			$values['recipe_ids'] = json_decode($values['recipe_ids'], false, 3);
			$values['related_ids'] = json_decode($values['related_ids'], false, 3);
			$values['tags'] = preg_split('~\s*,\s*~u', trim($values['tags']), -1, PREG_SPLIT_NO_EMPTY);
			$values['publish_at'] = $values['publish_at'] === '' ? null : $values['publish_at'];
			$photo = $values['photo'];
			try {
				$saved = $this->management->save($this->article['id'] ?? null, $values, $photo->hasFile() ? $photo : null,
					$values['share_photo']->hasFile() ? $values['share_photo'] : null);
			} catch (\InvalidArgumentException | \DomainException $error) {
				$form->addError($error->getMessage());
				return;
			}
			$message = $saved['status'] === 'scheduled' ? 'Vydání článku bylo naplánováno.' : 'Článek byl uložen.';
			$flash = $this->flashMessage($message, 'recipe-saved');
			$flash->draftKey = $this->article['id'] ?? 'new';
			$flash->draftToken = $values['draft_token'];
			$this->redirect('edit', ['id' => $saved['id']]);
		};
		return $form;
	}
}
