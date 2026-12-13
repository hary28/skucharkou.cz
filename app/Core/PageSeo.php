<?php declare(strict_types=1);

namespace App\Core;

use App\Model\Recipe\IngredientRepository;
use App\Model\Recipe\RecipeText;
use Nette\Application\UI\Presenter;
use Nette\Utils\Strings;


final class PageSeo
{
	private const CategoryDescriptions = [
		'snidane' => 'Co si dát k snídani? Vyberte si sladkou nebo slanou snídani podle chuti a času, který máte ráno na přípravu.',
		'polevky' => 'Hledáte polévku k obědu nebo něco teplého k večeři? Projděte si recepty na polévky, potřebné suroviny a postup vaření.',
		'salaty' => 'Připravte si salát k obědu nebo večeři. Vyberte si kombinaci surovin podle chuti a zjistěte, jak dlouho vám příprava zabere.',
		'testoviny' => 'Co uvařit z těstovin? Vyberte si recept podle surovin, doby přípravy a náročnosti. Postup vás provede vařením krok za krokem.',
		'dezerty' => 'Máte chuť na něco sladkého? Projděte si recepty na dezerty a vyberte si podle surovin, které máte po ruce.',
		'cukrovi' => 'Naplánujte si vánoční pečení. Porovnejte recepty na cukroví podle doby přípravy a zjistěte, co budete potřebovat na jednotlivé druhy.',
		'vecere' => 'Co dnes k večeři? Vyberte si lehké nebo vydatnější jídlo podle toho, kolik máte času a co najdete doma v lednici.',
	];


	public static function create(Presenter $presenter, array $data): array
	{
		$home = $presenter->link('//:Frontend:Home:default');
		$action = $presenter->getAction();
		$page = $data['paginator']->page ?? 1;
		$paging = $page > 1 ? ['page' => $page] : [];
		$url = null;
		$image = null;
		$imageAlt = 'S kuchařkou';
		$graph = [];
		$index = false;
		$title = 'Stránka není dostupná';
		$description = 'Vraťte se na hlavní stránku a vyberte si z našich receptů.';

		switch ($presenter->getName()) {
			case 'Error:Error4xx':
				if ($data['httpCode'] === 404) {
					$title = '404 – Stránku jsme nenašli';
				}
				break;

			case 'Frontend:Home':
				if ($action === 'cookies') {
					$title = 'Zásady používání cookies';
					$description = 'Jak používáme cookies a jak změnit souhlas s měřením návštěvnosti.';
					$url = $presenter->link('//:Frontend:Home:cookies');
					break;
				}
				$title = 'Recepty na každý den – co dnes uvařit?';
				$description = 'Vyberte si recept podle surovin v lednici, času nebo chuti. Najdete tu snídaně, polévky, hlavní jídla i dezerty s postupem krok za krokem.';
				if ($action === 'favorites') {
					$title = 'Oblíbené recepty';
					$description = 'Vaše oblíbené recepty uložené v tomto prohlížeči.';
					break;
				}
				$index = true;
				$url = $home;
				$graph[] = ['@type' => 'WebSite', 'name' => 'S kuchařkou', 'url' => $home, 'inLanguage' => 'cs-CZ'];
				break;

			case 'Frontend:Article':
				if ($action === 'detail') {
					$article = $data['article'];
					$title = $imageAlt = $article->title;
					$description = $article->body;
					$image = $article->image_path;
					$url = $presenter->link('//:Frontend:Article:detail', ['slug' => $presenter->getParameter('slug'), 'id' => $article->id]);
					$index = true;
					$graph[] = ['@type' => 'Article', 'headline' => $title, 'url' => $url, 'inLanguage' => 'cs-CZ'];
				} else {
					$title = 'Články o vaření' . ($page > 1 ? " – strana $page" : '');
					$description = 'Přečtěte si tipy na vaření a inspirujte se recepty z naší kuchyně.';
					$url = $presenter->link('//:Frontend:Article:default', $paging);
					$index = !empty($data['articles']);
				}
				break;

			case 'Frontend:Recipe':
				if ($data['preview'] ?? false) {
					$title = 'Náhled konceptu – ' . $data['recipe']->title;
					$description = 'Neveřejný náhled uloženého receptu.';
					break;
				}
				$recipe = $data['recipe'];
				$url = $presenter->link('//:Frontend:Recipe:detail', ['slug' => $recipe->slug]);
				$index = true;
				$title = $recipe->title . ' – recept';
				$description = trim($recipe->description) ?: "$recipe->title – suroviny a postup krok za krokem. Doba přípravy $recipe->preparation_minutes min.";
				$image = $recipe->image_path;
				$imageAlt = $recipe->title;
				$graph[] = self::recipe($data, $url, $home, $description);
				$graph[] = self::breadcrumbs($home, $recipe->title, $url);
				break;

			case 'Frontend:Catalog':
				if ($action === 'pantry' || $action === 'tips') {
					$title = $data['heading'];
					$description = $action === 'pantry'
						? 'Recepty podle toho, co máte doma. Upravte výběr surovin a zjistěte, co vám ještě chybí.'
						: 'Tipy na recepty podle vašeho výběru surovin, kategorie a času na přípravu.';
					break;
				}
				$directory = $presenter->link('//:Frontend:Catalog:ingredients');
				if ($action === 'search') {
					$title = $data['heading'];
					$description = 'Výsledky vyhledávání receptů podle názvu nebo suroviny.';
				} elseif ($action === 'all') {
					$crumb = $title = $data['heading'];
					$description = 'Projděte si všechny recepty a vyberte si podle chuti, času nebo náročnosti.';
					$url = $presenter->link('//:Frontend:Catalog:all', $paging);
					$index = !empty($data['recipes']);
				} elseif ($action === 'latest') {
					$crumb = $title = $data['heading'];
					$description = 'Prohlédněte si nejnovější recepty na S kuchařkou. Vyberte si podle času přípravy a náročnosti.';
					$url = $presenter->link('//:Frontend:Catalog:latest', $paging);
					$index = !empty($data['recipes']);
				} elseif ($action === 'inspiration') {
					$crumb = $data['heading'];
					$title = $crumb . ' – recepty';
					$description = "Výběr receptů „{$crumb}“. Porovnejte dobu přípravy a náročnost a vyberte si, co dnes uvaříte.";
					$url = $presenter->link('//:Frontend:Catalog:inspiration', ['slug' => $presenter->getParameter('slug')] + $paging);
					$index = !empty($data['recipes']);
				} elseif ($action === 'ingredients') {
					$title = 'Suroviny – recepty podle surovin';
					$description = 'Vyberte si surovinu z abecedního seznamu a zjistěte, co z ní uvařit nebo upéct.';
					$url = $presenter->link('//:Frontend:Catalog:ingredients', $paging);
					$index = !empty($data['ingredients']);
					$crumb = 'Suroviny';
				} elseif ($action === 'ingredient') {
					$item = $data['ingredient'];
					$crumb = $item->name;
					$title = Strings::firstUpper($crumb) . ' – recepty a tipy na vaření';
					$description = "Recepty se surovinou „{$crumb}“. Porovnejte dobu přípravy a vyberte si jídlo s podrobným postupem.";
					$url = $presenter->link('//:Frontend:Catalog:ingredient', ['id' => $item->id, 'slug' => IngredientRepository::slug($item->name)] + $paging);
					$image = $item->image_path;
					$imageAlt = $crumb;
					$index = !empty($data['recipes']);
				} else {
					$category = $data['category'];
					$crumb = $category->name;
					$title = $crumb . ' – recepty a inspirace';
					$description = trim($category->meta_description ?? '') ?: trim($category->description ?? '')
						?: self::CategoryDescriptions[$category->slug] ?? "Projděte si recepty z kategorie $crumb. Vyberte si podle času přípravy a náročnosti a pusťte se do vaření.";
					$url = $presenter->link('//:Frontend:Catalog:category', ['slug' => $category->slug] + $paging);
					$image = $category->image_path;
					$imageAlt = $crumb;
					$index = !empty($data['recipes']);
				}
				if ($page > 1) {
					$title .= " – strana $page";
					$description = "Strana $page. " . $description;
				}
				if (!$image && !empty($data['recipes'][0]->image_path)) {
					$image = $data['recipes'][0]->image_path;
					$imageAlt = $data['recipes'][0]->title;
				}
				if ($index) {
					$graph[] = self::breadcrumbs($home, $crumb, $url, $action === 'ingredient' ? $directory : null);
					$list = [];
					foreach ($data['recipes'] ?? $data['ingredients'] as $row) {
						$link = $action === 'ingredients'
							? $presenter->link('//:Frontend:Catalog:ingredient', ['id' => $row->id, 'slug' => IngredientRepository::slug($row->name)])
							: $presenter->link('//:Frontend:Recipe:detail', ['slug' => $row->slug]);
						$list[] = ['@type' => 'ListItem', 'position' => count($list) + 1, 'url' => $link];
					}
					$graph[] = ['@type' => 'CollectionPage', 'url' => $url, 'name' => $title,
						'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $list]];
				}
				break;

			case 'Frontend:Sign':
				$title = 'Přihlášení';
				$description = 'Přihlaste se ke svému účtu na skucharkou.cz.';
				break;
		}

		return [
			'title' => $title . ' | S kuchařkou',
			'description' => Strings::truncate(Strings::replace(trim($description), '~\s+~u', ' '), 160),
			'url' => $url,
			'index' => $index,
			'type' => isset($recipe) || isset($article) ? 'article' : 'website',
			'image' => $home . ($image ?: 'assets/frontend/top.jpg'),
			'imageAlt' => $image ? $imageAlt : 'S kuchařkou',
			'json' => $graph ? json_encode(['@context' => 'https://schema.org', '@graph' => $graph],
				JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) : null,
		];
	}


	private static function breadcrumbs(string $home, string $label, string $url, ?string $directory = null): array
	{
		$items = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Recepty', 'item' => $home]];
		if ($directory) {
			$items[] = ['@type' => 'ListItem', 'position' => 2, 'name' => 'Suroviny', 'item' => $directory];
		}
		$items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'name' => $label, 'item' => $url];
		return ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
	}


	private static function recipe(array $data, string $url, string $home, string $description): array
	{
		$row = $data['recipe'];
		$steps = [];
		foreach ($data['procedure'] as $part) {
			$items = array_map(static fn(string $step) => [
				'@type' => 'HowToStep', 'text' => RecipeText::toPlain($step),
			], $part['steps']);
			if ($part['title'] !== '') {
				$steps[] = ['@type' => 'HowToSection', 'name' => $part['title'], 'itemListElement' => $items];
			} else {
				array_push($steps, ...$items);
			}
		}
		$images = array_unique(array_filter([$row->image_path, ...array_column($data['photos'], 'image_path')]));
		return array_filter([
			'@type' => 'Recipe',
			'name' => $row->title,
			'url' => $url,
			'inLanguage' => 'cs-CZ',
			'image' => array_map(static fn($path) => $home . $path, array_values($images)),
			'description' => $description,
			'recipeYield' => $row->servings ? (string) $row->servings : null,
			'totalTime' => $row->preparation_minutes > 0 ? 'PT' . $row->preparation_minutes . 'M' : null,
			'recipeCategory' => array_column($data['recipeCategories'], 'name'),
			'recipeIngredient' => array_map(static fn($i) => trim($i['amount'] . ' ' . $i['name']), $data['ingredients']),
			'recipeInstructions' => $steps,
		]);
	}
}
