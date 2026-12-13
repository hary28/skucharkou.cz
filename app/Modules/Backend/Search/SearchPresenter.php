<?php declare(strict_types=1);

namespace App\Presentation\Backend\Search;

use App\Model\Admin\AdminSearchService;
use App\Presentation\Backend\BackendPresenter;
use Nette\Utils\Strings;


final class SearchPresenter extends BackendPresenter
{
	private const Groups = [
		'recipes' => ['Recepty', 'recipeManagement', ':Backend:Recipes:edit'],
		'ingredients' => ['Suroviny', 'recipeManagement', ':Backend:Ingredients:edit'],
		'users' => ['Uživatelé', 'userManagement', ':Backend:Users:edit'],
		'units' => ['Jednotky', 'catalogManagement', ':Backend:Units:edit'],
	];


	public function __construct(private readonly AdminSearchService $search)
	{
	}


	protected function requiredPermission(): string
	{
		return 'administration';
	}


	public function renderDefault(string $q = '', string $type = '', int $page = 1): void
	{
		$query = $this->normalizeQuery($q);
		$groups = $this->allowedGroups();
		$this->template->query = $query;
		$type = isset($groups[$type]) ? $type : '';
		$limit = $type === '' ? 10 : 30;
		if ($type !== '' && Strings::length($query) >= 2) {
			$page = $this->paginate($page, $this->search->count($type, $query), $limit)->getPage();
		} else {
			$page = 1;
		}
		$this->template->type = $type;
		$this->template->groups = array_map(static fn(array $group): string => $group[0], $groups);
		$this->template->results = $this->results($query, $type, $limit, $page);
	}


	public function actionResults(string $q = ''): void
	{
		$this->sendJson($this->results($this->normalizeQuery($q), '', 6));
	}


	private function normalizeQuery(string $query): string
	{
		return Strings::truncate(Strings::trim($query), 120, '');
	}


	private function allowedGroups(): array
	{
		return array_filter(self::Groups, fn(array $group): bool => $this->getUser()->isAllowed($group[1]));
	}


	private function results(string $query, string $type, int $limit, int $page = 1): array
	{
		if (Strings::length($query) < 2) {
			return [];
		}

		$results = [];
		foreach ($this->allowedGroups() as $key => [$label, , $destination]) {
			if ($type !== '' && $type !== $key) {
				continue;
			}
			$items = $this->search->find($key, $query, $limit + 1, ($page - 1) * $limit);
			if ($items === []) {
				continue;
			}
			$hasMore = count($items) > $limit;
			$items = array_slice($items, 0, $limit);
			$parameter = $key === 'units' ? 'code' : 'id';
			foreach ($items as &$item) {
				$item['url'] = $this->link($destination, [$parameter => $item['id']]);
				$item['modal'] = $key !== 'recipes';
			}
			unset($item);
			$results[] = [
				'label' => $label,
				'url' => $this->link('default', ['q' => $query, 'type' => $key, 'page' => 1]),
				'hasMore' => $hasMore,
				'items' => $items,
			];
		}
		return $results;
	}
}
