<?php declare(strict_types=1);

use App\Bootstrap;
use App\Model\Admin\UserRepository;
use Nette\Database\UniqueConstraintViolationException;
use Nette\Utils\Strings;
use Nette\Utils\Validators;

require __DIR__ . '/../vendor/autoload.php';

$email = UserRepository::normalizeEmail($argv[1] ?? '');
$name = trim($argv[2] ?? '');
if ($argc !== 3 || !Validators::isEmail($email) || Strings::length($email) > 254 || $name === '' || Strings::length($name) > 120) {
	fwrite(STDERR, 'Použití: php bin/create-admin.php spravce@example.cz "Jméno správce"' . PHP_EOL);
	exit(1);
}

$password = bin2hex(random_bytes(20));
try {
	$users = (new Bootstrap)->createContainer()->getByType(UserRepository::class);
	$users->create($name, $email, $password);
} catch (UniqueConstraintViolationException) {
	fwrite(STDERR, 'Účet s tímto e-mailem už existuje.' . PHP_EOL);
	exit(1);
} catch (Throwable) {
	fwrite(STDERR, 'Účet se nepodařilo vytvořit. Zkontrolujte připojení k databázi a schéma administrace.' . PHP_EOL);
	exit(1);
}

echo 'Účet: ', $email, PHP_EOL, 'Vygenerované heslo: ', $password, PHP_EOL;
