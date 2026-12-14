(() => {
	const data = document.querySelector('#recipe-ingredients-data');
	const editor = document.querySelector('#recipe-ingredient-editor');
	if (!data || !editor) return;
	const rows = editor.querySelector('[data-ingredient-rows]');
	const template = editor.querySelector('[data-ingredient-row]');

	function syncIngredients() {
		data.value = JSON.stringify(
			Array.from(rows.querySelectorAll(':scope > [data-sort-item]'), (row) =>
				Object.fromEntries(
					Array.from(row.querySelectorAll('[data-field]'), (input) => [input.dataset.field, input.value]),
				),
			),
		);
	}

	function addRow(values = {}) {
		const row = template.content.firstElementChild.cloneNode(true);
		for (const option of row.querySelectorAll('option[data-inactive]')) {
			if (option.value !== values.unit) option.remove();
		}
		for (const input of row.querySelectorAll('[data-field]')) {
			input.value = values[input.dataset.field] ?? '';
		}
		rows.append(row);
		return row;
	}

	let initial = [];
	try {
		const parsed = JSON.parse(data.value);
		initial = Array.isArray(parsed) ? parsed.slice(0, 200) : [];
	} catch (error) {
		if (!(error instanceof SyntaxError)) throw error;
	}
	for (const row of initial) addRow(row ?? {});
	if (!rows.children.length) addRow();

	editor.querySelector('[data-add-ingredient]').addEventListener('click', () => {
		if (rows.children.length < 200) addRow().querySelector('input').focus();
	});
	rows.addEventListener('click', (event) => {
		const remove = event.target.closest('[data-remove-ingredient]');
		if (!remove) return;
		const row = remove.closest('.ingredient-row');
		const next = row.nextElementSibling ?? row.previousElementSibling;
		row.remove();
		(next ?? addRow()).querySelector('input').focus();
		syncIngredients();
	});
	rows.addEventListener('input', syncIngredients);
	data.form.addEventListener('submit', syncIngredients);
	editor.hidden = false;
})();
