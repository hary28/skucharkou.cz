if (typeof Quill === 'function' && document.querySelector('#recipe-procedure-editor')) {
	const data = document.querySelector('#recipe-procedure-data');
	const fieldset = document.querySelector('#recipe-procedure-editor');
	const sections = fieldset.querySelector('[data-procedure-sections]');
	const sectionTemplate = fieldset.querySelector('[data-procedure-section]');
	const stepTemplate = fieldset.querySelector('[data-procedure-step]');
	const editors = new WeakMap();

	function syncProcedure() {
		data.value = JSON.stringify(
			Array.from(sections.children, (section) => ({
				title: section.querySelector('[data-section-title]').value,
				steps: Array.from(section.querySelectorAll('[data-procedure-steps] > [data-sort-item]'), (step) =>
					recipeRichHtml(editors.get(step)),
				),
			})),
		);
	}

	function addStep(section, html = '') {
		const step = stepTemplate.content.firstElementChild.cloneNode(true);
		const list = section.querySelector('[data-procedure-steps]');
		list.append(step);
		const editor = createRecipeRichEditor(
			step.querySelector('[data-step-editor]'),
			html,
			'Krok postupu',
			true,
		);
		editors.set(step, editor);
		return editor;
	}

	function addSection({ title = '', steps = [] } = {}) {
		const section = sectionTemplate.content.firstElementChild.cloneNode(true);
		sections.append(section);
		section.querySelector('[data-section-title]').value = title;
		for (const html of steps.length ? steps : ['']) addStep(section, html);
		return section;
	}

	for (const section of JSON.parse(data.dataset.safeSections)) addSection(section);
	if (!sections.children.length) addSection();

	fieldset.addEventListener('click', (event) => {
		const button = event.target.closest('button');
		if (!button) return;
		const section = button.closest('.procedure-form-section');
		if (button.matches('[data-add-section]') && sections.children.length < 40) {
			addSection().querySelector('[data-section-title]').focus();
		} else if (
			button.matches('[data-add-step]') &&
			sections.querySelectorAll('[data-step-editor]').length < 200
		) {
			addStep(section).focus();
		} else if (button.matches('[data-remove-step]')) {
			button.closest('[data-sort-item]').remove();
			section.querySelector('[data-add-step]').focus();
		} else if (button.matches('[data-remove-section]')) {
			section.remove();
			if (!sections.children.length) addSection();
			fieldset.querySelector('[data-add-section]').focus();
		}
	});

	data.form.addEventListener('submit', syncProcedure);
	fieldset.hidden = false;
}
