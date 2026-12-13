<?php declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
	exit(1);
}

// Read the legacy phpMyAdmin dump without executing SQL.
function legacyRows(string $file): Generator
{
	$table = null;
	foreach (new SplFileObject($file) as $line) {
		if (!$table) {
			if (preg_match('/^INSERT INTO .(recepty|recepty_galerie). /', $line, $match)) {
				$table = $match[1];
			}
			continue;
		}
		$line = trim($line);
		$row = str_getcsv(substr($line, 1, -2), ',', "'", '\\');
		if (count($row) !== ($table === 'recepty' ? 16 : 4) || !ctype_digit($row[0])) {
			throw new RuntimeException("Unexpected row in $table near ID " . substr($line, 1, 6));
		}
		yield $table => array_map(static fn($v) => trim(stripcslashes($v)), $row);
		if (str_ends_with($line, ';')) {
			$table = null;
		}
	}
	if ($table) {
		throw new RuntimeException('Incomplete dump');
	}
}

function cleanText(string $value): string
{
	return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $value)))));
}

$root = dirname(__DIR__, 2);
$source = $argv[1] ?? "$root/_codex/old/d2097_www.sql";
$published = $seen = $names = $photos = $stats = $candidates = [];
$files = array_flip(array_map('strtolower', scandir(dirname($source) . '/data/recepty')));
foreach (legacyRows($source) as $table => $row) {
	if ($table === 'recepty_galerie') {
		if (isset($files[strtolower(basename($row[2]))])) {
			$photos[$row[1]] = true;
		}
		continue;
	}
	[$id, $category, $title, $slug, $ingredients, $steps, , $servings, $time, $up, $down, $views, , $approved] = $row;
	$ingredients = cleanText($ingredients);
	$steps = cleanText($steps);
	$key = mb_strtolower(cleanText($title));
	$names[$key] = ($names[$key] ?? 0) + 1;
	$hash = sha1(mb_strtolower($ingredients . "\n" . $steps));
	$stats['status_' . $approved] = ($stats['status_' . $approved] ?? 0) + 1;
	if ($approved === '1') {
		$published[$hash] = ($published[$hash] ?? 0) + 1;
	}
	$seen[$hash] = ($seen[$hash] ?? 0) + 1;
	$checks = [
		'total' => true,
		'approved' => $approved === '1',
		'servings' => (int) $servings > 0,
		'time' => (int) $time > 0,
		'votes' => $up + $down > 0,
		'empty' => !$ingredients || !$steps,
		'short' => mb_strlen($steps) < 150,
	];
	foreach ($checks as $name => $ok) {
		$stats[$name] = ($stats[$name] ?? 0) + (int) $ok;
	}
	if ($checks['approved'] && $checks['time'] && $key !== ''
		&& mb_strlen($steps) >= 300 && mb_strlen($ingredients) >= 60
		&& preg_match_all('/\d+(?:[,.]\d+)?/', $ingredients) >= 3
	) {
		$candidates[] = [(int) $views, $id, $title, $slug, $servings, $time, $up, $down, $ingredients, $steps, $hash];
	}
}

rsort($candidates);
$stats['duplicate_approved'] = array_sum($published) - count($published);
$stats['photos'] = count($photos);
$stats['repeated_titles'] = count(array_filter($names, fn($n) => $n > 1));
$stats['duplicate_excess'] = array_sum($seen) - count($seen);
$stats['candidates'] = count($candidates);
if (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) {
	return;
}
$out = fopen("$root/temp/recipe-review.csv", 'wb');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['Zobrazení', 'ID', 'Název', 'Slug', 'Porce', 'Čas', 'Plus', 'Minus', 'Suroviny', 'Postup', 'Foto'], ';', '"', '');
$selected = [];
foreach ($candidates as $item) {
	$hash = array_pop($item);
	$key = mb_strtolower(cleanText($item[2]));
	if (isset($selected[$key]) || $published[$hash] > 1) {
		continue;
	}
	$selected[$key] = true;
	$item[] = isset($photos[$item[1]]) ? 'ano' : 'ne';
	fputcsv($out, array_map(static fn($v) => preg_match('/^\s*[=+@-]/u', (string) $v) ? "'" . $v : $v, $item), ';', '"', '');
	if (count($selected) === 100) {
		break;
	}
}
fclose($out);
$stats['selected'] = count($selected);
echo json_encode($stats, JSON_PRETTY_PRINT), PHP_EOL;
