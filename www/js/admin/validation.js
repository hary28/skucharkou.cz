(() => {
	const feedback = new WeakMap();
	const scheduled = new WeakSet();
	let nextId = 0;

	function messageFor(field) {
		const validity = field.validity;
		if (validity.valueMissing) return field.tagName === 'SELECT' ? 'Vyberte možnost.' : 'Vyplňte toto pole.';
		if (validity.typeMismatch && field.type === 'email') return 'Zadejte platnou e-mailovou adresu.';
		if (validity.badInput) return 'Zadejte číslo.';
		if (validity.rangeUnderflow) return `Zadejte hodnotu nejméně ${field.min}.`;
		if (validity.rangeOverflow) return `Zadejte hodnotu nejvýše ${field.max}.`;
		if (validity.patternMismatch) return 'Zkontrolujte formát hodnoty.';
		return field.validationMessage;
	}

	function markInvalid(field) {
		let state = feedback.get(field);
		if (!state) {
			const error = document.createElement('span');
			error.className = 'admin-field-error';
			error.id = `admin-validation-error-${++nextId}`;
			state = {
				error,
				invalid: field.getAttribute('aria-invalid'),
				description: field.getAttribute('aria-describedby'),
				hadClass: field.classList.contains('is-invalid'),
			};
			feedback.set(field, state);
			field.after(error);
			field.setAttribute('aria-invalid', 'true');
			field.setAttribute('aria-describedby', [state.description, error.id].filter(Boolean).join(' '));
			field.classList.add('is-invalid');
			field.dataset.adminClientInvalid = '';
		}
		state.error.textContent = messageFor(field);
	}

	function restoreAttribute(field, name, value) {
		if (value === null) field.removeAttribute(name);
		else field.setAttribute(name, value);
	}

	function clearError(field) {
		const { error, invalid, description, hadClass } = feedback.get(field);
		error.remove();
		restoreAttribute(field, 'aria-invalid', invalid);
		restoreAttribute(field, 'aria-describedby', description);
		field.classList.toggle('is-invalid', hadClass);
		delete field.dataset.adminClientInvalid;
		feedback.delete(field);
	}

	function updateSummary(form) {
		const fields = Array.from(form.querySelectorAll('[data-admin-client-invalid]'));
		let summary = form.querySelector('[data-admin-client-summary]');
		if (!fields.length) {
			summary?.remove();
			return;
		}
		if (!summary) {
			summary = document.createElement('div');
			summary.className = 'alert alert-danger admin-validation-summary';
			summary.dataset.adminClientSummary = '';
			summary.setAttribute('role', 'alert');
			form.prepend(summary);
		}
		const heading = document.createElement('strong');
		heading.textContent = 'Zkontrolujte tato pole';
		const list = document.createElement('ul');
		for (const field of fields) {
			const name = field.labels?.[0]?.textContent.trim() || field.name;
			const item = document.createElement('li');
			item.textContent = name;
			list.append(item);
		}
		summary.replaceChildren(heading, list);
	}

	document.addEventListener(
		'invalid',
		(event) => {
			const field = event.target;
			const form = field.form;
			if (!form?.matches('[data-admin-validation]')) return;
			event.preventDefault();
			markInvalid(field);
			if (scheduled.has(form)) return;
			scheduled.add(form);
			requestAnimationFrame(() => {
				scheduled.delete(form);
				updateSummary(form);
				form.querySelector('[data-admin-client-invalid]')?.focus();
			});
		},
		true,
	);

	function onEdit(event) {
		const field = event.target;
		if (!feedback.has(field)) return;
		if (field.validity.valid) clearError(field);
		else markInvalid(field);
		updateSummary(field.form);
	}

	document.addEventListener('input', onEdit);
	document.addEventListener('change', onEdit);
})();
