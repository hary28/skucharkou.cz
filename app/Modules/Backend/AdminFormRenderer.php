<?php declare(strict_types=1);

namespace App\Presentation\Backend;

use Nette\Forms\Control;
use Nette\Forms\Rendering\DefaultFormRenderer;
use Nette\Utils\Html;


final class AdminFormRenderer extends DefaultFormRenderer
{
	public function __construct()
	{
		$this->wrappers['controls']['container'] = 'div class=admin-form-fields';
		$this->wrappers['pair']['container'] = 'div class=admin-form-field';
		$this->wrappers['label']['container'] = 'div class=admin-form-label';
		$this->wrappers['control']['container'] = 'div class=admin-form-control';
		$this->wrappers['control']['errorcontainer'] = 'div class=admin-field-error';
		$this->wrappers['error']['container'] = Html::el('ul', [
			'class' => 'alert alert-danger admin-validation-summary',
			'role' => 'alert',
		]);
	}


	public function renderErrors(?Control $control = null, bool $own = false): string
	{
		return parent::renderErrors($control, $own);
	}
}
