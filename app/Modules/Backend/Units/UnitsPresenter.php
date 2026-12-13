<?php declare(strict_types=1);

namespace App\Presentation\Backend\Units;

use App\Model\Recipe\UnitRepository;
use App\Presentation\Backend\AdminForm;
use App\Presentation\Backend\BackendPresenter;
use Nette\Application\UI\Form;
use Nette\Database\ForeignKeyConstraintViolationException;
use Nette\Database\Row;
use Nette\Database\UniqueConstraintViolationException;
use Nette\Utils\Strings;


final class UnitsPresenter extends BackendPresenter
{
	private ?Row $unit = null;


	public function __construct(private readonly UnitRepository $units)
	{
	}


	protected function requiredPermission(): string
	{
		return 'catalogManagement';
	}


	public function renderDefault(): void
	{
		$this->template->units = $this->units->list();
	}

	protected function createComponentOrderForm(): Form
	{
		$form = new Form;
		$form->addHidden('order')->setRequired();
		$form->onSuccess[] = function (Form $form, array $values): void {
			if ($this->getAction() !== 'default' || !$this->isAjax()) {
				$this->error();
			}
			$order = json_decode($values['order'], true);
			if (!is_array($order) || !array_is_list($order) || array_filter($order, 'is_string') !== $order) {
				$this->getHttpResponse()->setCode(400);
				$this->sendJson(['message' => 'Neplatné pořadí jednotek.']);
			}
			if (!$this->units->reorder($order)) {
				$this->getHttpResponse()->setCode(409);
				$this->sendJson(['message' => 'Seznam jednotek se mezitím změnil. Obnovte stránku a zkuste to znovu.']);
			}
			$this->sendJson(['saved' => true]);
		};
		return $form;
	}


	public function actionEdit(string $code): void
	{
		$this->unit = $this->units->find($code) ?? $this->error('Jednotka nebyla nalezena.');
	}

	public function actionDelete(string $code): void
	{
		$this->actionEdit($code);
	}


	public function renderDelete(): void
	{
		$this->template->unit = $this->unit;
		$this->template->usedInRecipes = $this->units->isUsedInRecipes($this->unit->code);
	}


	protected function createComponentDeleteForm(): Form
	{
		$form = new AdminForm;
		$form->addProtection('Platnost formuláře vypršela. Otevřete potvrzení znovu.');
		$form->addSubmit('delete', 'Smazat jednotku')->renderAsButton();
		$form->onSuccess[] = function (Form $form): void {
			if ($this->getAction() !== 'delete' || $this->unit === null) {
				$this->error();
			}
			try {
				$deleted = $this->units->delete($this->unit->code);
			} catch (ForeignKeyConstraintViolationException) {
				$form->addError('Jednotka je používaná a nelze ji smazat.');
				return;
			}
			if (!$deleted) {
				$this->error('Jednotka nebyla nalezena.');
			}
			if ($this->isAjax()) {
				$this->sendJson([
					'removedRow' => 'unit-' . $this->unit->code,
					'message' => 'Jednotka byla smazána.',
					'redirect' => $this->link('default'),
				]);
			}
			$this->flashMessage('Jednotka byla smazána.');
			$this->redirect('default');
		};
		return $form;
	}


	public function renderCreate(): void
	{
		$this->prepareFormView('Nová jednotka');
	}


	public function renderEdit(): void
	{
		$this->prepareFormView('Upravit jednotku');
	}


	private function prepareFormView(string $heading): void
	{
		$this->setView('form');
		$this->template->heading = $heading;
		$this->template->code = $this->unit?->code;
	}


	protected function createComponentUnitForm(): Form
	{
		$form = new AdminForm;
		if ($this->unit === null) {
			$form->addText('code', 'Kód', maxLength: 40)
				->setRequired('Zadejte kód jednotky.')
				->addRule(Form::MaxLength, 'Kód může mít nejvýše %d znaků.', 40)
				->setOption('description', 'Například g, ks nebo lžíce. Kód po uložení zůstává stejný.');
		}
		$form->addText('label', 'Název v nabídce', maxLength: 80)
			->setRequired('Zadejte název jednotky.')
			->addRule(Form::MaxLength, 'Název může mít nejvýše %d znaků.', 80);
		$form->addText('grams', 'Gramů v jedné jednotce')
			->setHtmlAttribute('inputmode', 'decimal')
			->addRule(Form::Pattern, 'Zadejte číslo s nejvýše šesti desetinnými místy.', '[0-9]{1,6}(?:[.,][0-9]{1,6})?')
			->setOption('description', 'Vyplňte jen tehdy, když převod platí pro všechny suroviny.');
		$form->addCheckbox('active', 'Nabízet u nových položek');
		$form->addSaveButton($this->unit ? 'Uložit změny' : 'Přidat jednotku', $this->unit === null);
		$form->setDefaults([
			'label' => $this->unit?->label ?? '',
			'grams' => $this->unit?->grams_per_unit,
			'active' => (bool) ($this->unit?->is_active ?? true),
		]);
		$form->onSuccess[] = $this->saveUnit(...);
		return $form;
	}


	private function saveUnit(Form $form, array $values): void
	{
		if (!in_array($this->getAction(), ['create', 'edit'], true)) {
			$this->error();
		}
		$grams = $values['grams'] === '' ? null : str_replace(',', '.', $values['grams']);
		if ($grams !== null && (float) $grams <= 0) {
			$form['grams']->addError('Převod na gramy musí být větší než nula.');
			return;
		}

		$fields = [
			'label' => $values['label'],
			'grams_per_unit' => $grams,
			'is_active' => (int) $values['active'],
		];
		if ($this->unit === null) {
			$code = Strings::lower($values['code']);
			if (!preg_match('~^[\p{L}\p{N}]+(?:[-_][\p{L}\p{N}]+)*$~uD', $code)) {
				$form['code']->addError('Použijte písmena, číslice, pomlčky nebo podtržítka.');
				return;
			}
			$fields['code'] = $code;
		}

		try {
			$this->units->save($this->unit?->code, $fields);
		} catch (UniqueConstraintViolationException) {
			$form['code']->addError('Jednotka s tímto kódem už existuje.');
			return;
		} catch (\DomainException $error) {
			$form->addError($error->getMessage());
			return;
		}
		$this->flashMessage('Jednotka byla uložena.');
		$this->redirect('default');
	}
}
