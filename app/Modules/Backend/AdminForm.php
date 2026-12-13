<?php declare(strict_types=1);

namespace App\Presentation\Backend;

use Nette\Application\UI\Form;
use Nette\Forms\Controls\SubmitButton;


final class AdminForm extends Form
{
	public function __construct()
	{
		parent::__construct();
		self::applyStyles($this);
	}

	public function addSaveButton(string $caption, bool $creating): SubmitButton
	{
		$button = $this->addSubmit('save', $caption)->renderAsButton();
		$button->getControlPrototype()->addClass($creating ? 'btn-add' : 'btn-save');
		return $button;
	}


	public static function applyStyles(Form $form): Form
	{
		$form->setRenderer(new AdminFormRenderer);
		$form->getElementPrototype()->setAttribute('data-admin-validation', '');

		$form->onRender[] = static function (Form $form): void {
			foreach ($form->getControls() as $control) {
				$classes = match ($control->getOption('type')) {
					'text', 'textarea', 'file' => 'form-control',
					'select' => 'form-select',
					'button' => match ($control->getName()) {
						'delete' => 'btn btn-danger',
						'deny' => 'btn btn-outline-secondary',
						default => 'btn btn-primary',
					},
					default => null,
				};
				if ($classes !== null) {
					$prototype = $control->getControlPrototype()->addClass($classes);
					if ($control->hasErrors()) {
						$prototype->addClass('is-invalid')->setAttribute('aria-invalid', 'true');
					}
				}
			}
		};
		return $form;
	}
}
