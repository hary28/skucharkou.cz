<?php declare(strict_types=1);

namespace App\Presentation\Error\Error4xx;

use App\Presentation\SessionPresenter;
use Nette;
use Nette\Application\Attributes\Requires;


/**
 * Handles 4xx HTTP error responses.
 */
#[Requires(methods: '*', forward: true)]
final class Error4xxPresenter extends SessionPresenter
{
	public function renderDefault(Nette\Application\BadRequestException $exception): void
	{
		// renders the appropriate error template based on the HTTP status code
		$code = $exception->getCode();
		$this->getHttpResponse()->setCode($code);
		$this->getHttpResponse()->setHeader('Cache-Control', 'private, no-store');
		$file = is_file($file = __DIR__ . "/$code.latte")
			? $file
			: __DIR__ . '/4xx.latte';
		$this->template->httpCode = $code;
		$this->template->setFile($file);
		$this->setLayout(__DIR__ . '/../../Frontend/@layout.latte');
	}
}
