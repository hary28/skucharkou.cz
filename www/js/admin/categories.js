for (const picker of document.querySelectorAll('.category-picker')) {
	const search = picker.querySelector('input');
	const chosen = picker.querySelector('.chosen-categories');
	const empty = picker.querySelector('[role="status"]');
	const normalize = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();
	const groups = Array.from(picker.parentElement.querySelectorAll('details'), (group) => ({
		group,
		items: Array.from(group.querySelectorAll(chosen ? 'label' : '.account'), (item) => ({
			item,
			name: normalize((item.querySelector('h2') ?? item).textContent),
		})),
	}));
	let filtering = false;
	function filter() {
		const query = normalize(search.value);
		for (const entry of groups) {
			const { group, items } = entry;
			if (!filtering) entry.open = group.open;
			for (const { item, name } of items) item.hidden = !name.includes(query);
			group.hidden = !items.some(({ item }) => !item.hidden);
			group.open = query ? !group.hidden : entry.open;
		}
		filtering = Boolean(query);
		empty.hidden = groups.some(({ group }) => !group.hidden);
	}
	function renderSelection() {
		const selected = picker.parentElement.querySelectorAll('details input:checked');
		chosen.replaceChildren();
		for (const checkbox of selected) {
			const button = document.createElement('button');
			button.type = 'button';
			button.className = 'btn btn-outline-secondary';
			const label = checkbox.closest('label').textContent.trim();
			button.textContent = label + ' ×';
			button.setAttribute('aria-label', 'Odebrat kategorii ' + label);
			button.addEventListener('click', () => {
				checkbox.checked = false;
				checkbox.dispatchEvent(new Event('change', { bubbles: true }));
				search.focus();
			});
			chosen.append(button);
		}
	}
	picker.hidden = false;
	search.addEventListener('input', filter);
	search.addEventListener('keydown', (event) => {
		if (event.key === 'Enter') event.preventDefault();
	});
	if (chosen) {
		picker.parentElement.addEventListener('change', renderSelection);
		renderSelection();
	}
}
