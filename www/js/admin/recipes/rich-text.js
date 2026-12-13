function createRecipeRichEditor(container, html, label, compact = false) {
	const editor = new Quill(container, {
		theme: 'snow',
		formats: ['bold', 'italic', 'underline', 'strike', 'header', 'list'],
		modules: {
			toolbar: compact
				? [['bold', 'italic'], ['clean']]
				: [
						[{ header: [2, 3, false] }],
						['bold', 'italic', 'underline', 'strike'],
						[{ list: 'ordered' }, { list: 'bullet' }],
						['clean'],
					],
			history: { userOnly: true },
		},
	});
	editor.setContents(editor.clipboard.convert({ html: html }));
	editor.root.setAttribute('role', 'textbox');
	editor.root.setAttribute('aria-multiline', 'true');
	editor.root.setAttribute('aria-label', label);

	const toolbar = editor.getModule('toolbar').container;
	toolbar.classList.add('recipe-toolbar');
	toolbar.setAttribute('aria-label', 'Formátování: ' + label);
	const labels = {
		'.ql-header .ql-picker-label': 'Nadpis',
		'.ql-bold': 'Tučně',
		'.ql-italic': 'Kurzíva',
		'.ql-underline': 'Podtržení',
		'.ql-strike': 'Přeškrtnutí',
		'.ql-list[value="ordered"]': 'Číslování',
		'.ql-list[value="bullet"]': 'Odrážky',
		'.ql-clean': 'Zrušit formátování',
	};
	for (const [selector, label] of Object.entries(labels)) {
		const control = toolbar.querySelector(selector);
		control?.setAttribute('title', label);
		control?.setAttribute('aria-label', label);
	}

	return editor;
}

function recipeRichHtml(editor) {
	return editor.getText().trim() ? editor.getSemanticHTML().replaceAll('&nbsp;', ' ') : '';
}

if (typeof Quill === 'function') {
	for (const textarea of document.querySelectorAll('textarea[data-rich-html]')) {
		const wrapper = document.createElement('div');
		wrapper.className = 'rich-editor';
		const container = document.createElement('div');
		wrapper.append(container);
		textarea.before(wrapper);

		const label = textarea.labels[0];
		const editor = createRecipeRichEditor(
			container,
			textarea.dataset.richHtml,
			label?.textContent.trim() || 'Formátovaný text',
		);
		if (textarea.getAttribute('aria-invalid') === 'true') editor.root.setAttribute('aria-invalid', 'true');
		label?.addEventListener('click', (event) => {
			event.preventDefault();
			editor.focus();
		});

		const sync = () => {
			textarea.value = recipeRichHtml(editor);
		};
		editor.on('text-change', sync);
		textarea.form.addEventListener('submit', sync);
		textarea.hidden = true;
		textarea.required = false;
		sync();
	}
}
