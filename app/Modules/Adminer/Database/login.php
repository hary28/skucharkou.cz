<?php declare(strict_types=1);

// Adminer calls this global hook after loading its own classes.
function adminer_object(): Adminer\Adminer
{
	return new class extends Adminer\Adminer {
		public function loginFormField($name, $heading, $input)
		{
			if (isset(SKUCHARKOU_ADMINER_DEFAULTS[$name]) && !isset($_GET[$name]) && !isset($_POST['auth'])) {
				$value = htmlspecialchars(SKUCHARKOU_ADMINER_DEFAULTS[$name], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$input = str_replace(["value=''", 'value=""'], 'value="' . $value . '"', $input);
			}
			return parent::loginFormField($name, $heading, $input);
		}
	};
}
