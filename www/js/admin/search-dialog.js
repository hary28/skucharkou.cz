function initializeAdminSearch(dialog) {
	const modal = bootstrapUI.Modal.getOrCreateInstance(dialog);
	const trigger = document.querySelector('[data-admin-search-open]');
	const input = dialog.querySelector('input[type="search"]');
	const results = dialog.querySelector('.command-results');
	const status = dialog.querySelector('[data-search-status]');
	const actions = dialog.querySelector('[data-command-actions]').content;
	const normalize = (value) => value.toLocaleLowerCase('cs').normalize('NFD').replace(/\p{M}/gu, '').trim();
	const localGroups = [
		['Akce', Array.from(actions.querySelectorAll('[data-command]'))],
		['Stránky', Array.from(document.querySelectorAll('.admin-sidebar [data-command]'))],
	].map(([label, links]) => ({
		label,
		items: links.map((link) => ({
			title: link.textContent.trim(),
			words: normalize(link.textContent + ' ' + link.dataset.keywords),
			url: link.href,
			modal: link.hasAttribute('data-admin-modal'),
		})),
	}));
	let remote = [];
	let options = [];
	let selected = -1;
	let debounce;
	let pending;
	let opener;

	function select(index, scroll = false) {
		if (!options.length) return;
		if (selected >= 0) options[selected]?.setAttribute('aria-selected', 'false');
		selected = (index + options.length) % options.length;
		const option = options[selected];
		option.setAttribute('aria-selected', 'true');
		input.setAttribute('aria-activedescendant', option.id);
		if (scroll) option.scrollIntoView({ block: 'nearest' });
	}

	function render(message = '') {
		options = [];
		selected = -1;
		results.replaceChildren();
		input.removeAttribute('aria-activedescendant');
		const words = normalize(input.value).split(/\s+/).filter(Boolean);
		const groups = localGroups
			.map((group) => ({
				label: group.label,
				items: group.items.filter((item) => words.every((word) => item.words.includes(word))),
			}))
			.concat(remote);

		for (const group of groups) {
			if (group.items.length === 0) continue;
			const box = document.createElement('div');
			box.setAttribute('role', 'group');
			box.setAttribute('aria-label', group.label);
			const heading = document.createElement('div');
			heading.className = 'command-group-title';
			heading.textContent = group.label;
			box.append(heading);
			for (const item of group.items) {
				const link = document.createElement('a');
				link.id = 'admin-command-option-' + options.length;
				link.href = item.url;
				if (item.modal) link.setAttribute('data-admin-modal', '');
				link.tabIndex = -1;
				link.setAttribute('role', 'option');
				link.setAttribute('aria-selected', 'false');
				link.className = 'command-option';
				const title = document.createElement('strong');
				title.textContent = item.title;
				link.append(title);
				if (item.detail) {
					const detail = document.createElement('small');
					detail.textContent = item.detail;
					link.append(detail);
				}
				const index = options.push(link) - 1;
				link.addEventListener('pointerenter', () => select(index));
				box.append(link);
			}
			results.append(box);
		}
		input.setAttribute('aria-expanded', String(options.length > 0));
		if (options.length) select(0);
		status.textContent = message || (options.length === 0 ? 'Nic jsme nenašli.' : '');
		results.scrollTop = 0;
	}

	async function fetchResults(query, controller) {
		try {
			const url = new URL(dialog.dataset.resultsUrl, location.href);
			url.searchParams.set('q', query);
			const response = await fetch(url, {
				signal: controller.signal,
				headers: { Accept: 'application/json' },
			});
			if (!response.ok || response.redirected) throw new Error('Search request failed');
			const groups = await response.json();
			if (controller.signal.aborted) return;
			remote = groups;
			render();
		} catch {
			if (!controller.signal.aborted) render('Vyhledávání záznamů se nepodařilo načíst.');
		}
	}

	function search() {
		clearTimeout(debounce);
		pending?.abort();
		remote = [];
		const query = input.value.trim();
		render(query.length >= 2 ? 'Hledám…' : '');
		if (query.length < 2) return;
		const controller = new AbortController();
		pending = controller;
		debounce = setTimeout(() => fetchResults(query, controller), 200);
	}

	function open() {
		if (document.querySelector('.modal.show')) return;
		opener = document.activeElement;
		input.value = '';
		search();
		modal.show(trigger);
	}

	trigger.addEventListener('click', (event) => {
		if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
		event.preventDefault();
		open();
	});
	document.addEventListener('keydown', (event) => {
		if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 'k') {
			event.preventDefault();
			if (dialog.classList.contains('show')) modal.hide();
			else open();
		}
	});
	input.addEventListener('input', search);
	input.addEventListener('keydown', (event) => {
		if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
			event.preventDefault();
			select(selected + (event.key === 'ArrowDown' ? 1 : -1), true);
		} else if (event.key === 'Enter' && selected >= 0) {
			event.preventDefault();
			options[selected].click();
		}
	});
	dialog.addEventListener('shown.bs.modal', () => input.focus());
	dialog.addEventListener('hidden.bs.modal', () => {
		clearTimeout(debounce);
		pending?.abort();
		opener?.focus();
	});
}
