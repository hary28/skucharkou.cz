document.querySelector('[data-edit-pantry]')?.addEventListener('click', fridge);

function fridge() {
	const template = byId('pantry-template');
	const panel = template.content.firstElementChild.cloneNode(true);
	showPanel(panel);
	const input = panel.querySelector('input');
	const options = panel.querySelector('.guide-options');
	const selected = panel.querySelector('.pantry-selected');
	const find = panel.querySelector('[data-find]');
	const clear = panel.querySelector('[data-clear]');
	const tabs = panel.querySelectorAll('[data-kind]');
	const draft = {
		include: new Set(JSON.parse(template.dataset.include)),
		exclude: new Set(JSON.parse(template.dataset.exclude)),
	};
	let kind = 'include';
	let timer;
	let request;

	function refreshSelection() {
		selected.replaceChildren();
		for (const key of ['include', 'exclude']) {
			for (const name of draft[key]) {
				const remove = guideButton((key === 'exclude' ? 'Bez: ' : '') + name, () => {
					const index = Array.from(selected.children).indexOf(remove);
					draft[key].delete(name);
					refreshSelection();
					(selected.children[index] || selected.lastElementChild || input).focus();
				});
				remove.insertAdjacentHTML('beforeend', ' ' + siteIcon('close'));
				remove.setAttribute('aria-label', 'Odebrat: ' + remove.textContent.trim());
				remove.dataset.remove = key;
				selected.append(remove);
			}
		}
		for (const tab of tabs) {
			tab.setAttribute('aria-pressed', String(kind === tab.dataset.kind));
		}
		for (const button of options.querySelectorAll('[data-name]')) {
			const active = draft[kind].has(button.dataset.name);
			button.setAttribute('aria-pressed', String(active));
			button.disabled = !active && draft[kind].size >= 16;
		}
		find.disabled = clear.disabled = !draft.include.size && !draft.exclude.size;
		input.placeholder = draft[kind].size >= 16 ? 'Vybráno maximum 16 surovin' : 'Hledat surovinu…';
	}

	function toggle(name) {
		const other = kind === 'include' ? 'exclude' : 'include';
		draft[other].delete(name);
		if (draft[kind].has(name)) draft[kind].delete(name);
		else draft[kind].add(name);
		refreshSelection();
		selected.scrollTop = selected.scrollHeight;
		if (input.value) {
			input.focus();
			input.value = '';
			loadOptions();
		}
	}

	async function loadOptions(page = 1, trigger = null) {
		if (trigger?.getAttribute('aria-disabled') === 'true') return;
		request?.abort();
		const controller = new AbortController();
		request = controller;
		if (trigger) trigger.setAttribute('aria-disabled', 'true');
		else if (page === 1) options.textContent = 'Hledám suroviny…';
		try {
			const data = await requestRecipes(template.dataset.optionsUrl, { q: input.value.trim(), page }, controller.signal);
			if (controller.signal.aborted || !panel.isConnected) return;
			const restore = trigger && document.activeElement === trigger;
			trigger?.remove();
			const start = options.children.length;
			if (page === 1) {
				options.replaceChildren();
				options.scrollTop = 0;
			}
			for (const item of data.options) {
				const button = guideButton(item.name, () => toggle(item.name));
				button.dataset.name = item.name;
				if (item.photo) {
					const image = document.createElement('img');
					image.src = publicBase + '/' + item.photo;
					image.alt = '';
					button.prepend(image);
				}
				const count = document.createElement('span');
				count.textContent = item.matches;
				count.title = 'Počet receptů';
				button.append(count);
				options.append(button);
			}
			if (data.hasMore) {
				const more = guideButton('Zobrazit další', () => {
					loadOptions(page + 1, more);
				});
				options.append(more);
			}
			if (!options.children.length) options.textContent = 'Takovou surovinu jsme v receptech nenašli.';
			refreshSelection();
			if (restore) (options.children[start] || input).focus();
		} catch {
			if (!controller.signal.aborted) {
				const restore = trigger && document.activeElement === trigger;
				trigger?.remove();
				const retry = guideButton('Zkusit načíst suroviny znovu', () => {
					loadOptions(page, retry);
				});
				if (page === 1) options.replaceChildren(retry);
				else options.append(retry);
				if (restore) retry.focus();
			}
		}
	}

	for (const tab of tabs) {
		tab.addEventListener('click', () => {
			kind = tab.dataset.kind;
			refreshSelection();
		});
	}
	input.addEventListener('input', () => {
		request?.abort();
		clearTimeout(timer);
		options.textContent = 'Hledám suroviny…';
		timer = setTimeout(() => loadOptions(), 220);
	});
	clear.addEventListener('click', () => {
		input.focus();
		draft.include.clear();
		draft.exclude.clear();
		kind = 'include';
		input.value = '';
		clearTimeout(timer);
		refreshSelection();
		loadOptions();
	});
	find.addEventListener('click', () => {
		const url = new URL(template.dataset.resultsUrl, location.href);
		for (const key of ['include', 'exclude']) {
			for (const name of draft[key]) {
				url.searchParams.append(key + '[]', name);
			}
		}
		location.assign(url);
	});
	detail.addEventListener('close', () => {
		clearTimeout(timer);
		request?.abort();
	}, { once: true });
	refreshSelection();
	loadOptions();
}
