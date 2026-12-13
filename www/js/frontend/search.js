const byId = (id) => document.getElementById(id);
const searchForm = byId('search-form');
const { base: publicBase, suggestionsUrl } = searchForm.dataset;

async function requestRecipes(endpoint, parameters = {}, signal) {
	const url = new URL(endpoint, location.href);
	for (const [key, value] of Object.entries(parameters)) {
		if (Array.isArray(value)) {
			for (const item of value) url.searchParams.append(key + '[]', item);
		} else {
			url.searchParams.set(key, value);
		}
	}
	const response = await fetch(url, { signal, headers: { Accept: 'application/json' } });
	if (!response.ok || response.redirected) throw new Error('Recipe request failed');
	return response.json();
}

const q = byId('q');
const suggestions = byId('search-suggestions');
const searchDialog = byId('search-dialog');
const searchStatus = byId('search-status');

if (searchDialog) {
	for (const trigger of document.querySelectorAll('.search-trigger, [data-open-search]')) {
		trigger.addEventListener('click', () => {
			closeSiteMenu();
			searchDialog.showModal();
			q.focus();
			q.select();
		});
	}
	searchDialog.querySelector('.search-close').addEventListener('click', () => searchDialog.close());
	searchDialog.addEventListener('click', (event) => {
		if (event.target !== searchDialog) return;
		const rect = searchDialog.getBoundingClientRect();
		if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) {
			searchDialog.close();
		}
	});
	searchDialog.addEventListener('close', closeSuggestions);
}

function showSearchStatus(message) {
	searchStatus.textContent = message;
}

const searchField = q.closest('.search-field');
let suggestionsRequest;
let suggestionsTimer;
let activeSuggestion = -1;
let suggestionOptions = [];

function positionSuggestions() {
	if (searchDialog || suggestions.hidden) return;

	const gap = 8;
	const field = searchField.getBoundingClientRect();
	const viewportTop = window.visualViewport?.offsetTop ?? 0;
	const viewportBottom = viewportTop + (window.visualViewport?.height ?? window.innerHeight);
	const spaceBelow = viewportBottom - field.bottom - gap * 2;
	const spaceAbove = field.top - viewportTop - gap * 2;
	const above = spaceBelow < 160 && spaceAbove > spaceBelow;

	suggestions.toggleAttribute('data-above', above);
	suggestions.style.top = (above ? field.top - gap : field.bottom + gap) + 'px';
	suggestions.style.left = field.left + 'px';
	suggestions.style.width = field.width + 'px';
	suggestions.style.setProperty(
		'--suggestions-available-height',
		Math.max(0, above ? spaceAbove : spaceBelow) + 'px',
	);
}

function closeSuggestions() {
	clearTimeout(suggestionsTimer);
	suggestionsRequest?.abort();
	suggestionsRequest = undefined;
	suggestions.hidden = true;
	showSearchStatus('');
	q.setAttribute('aria-expanded', 'false');
	q.removeAttribute('aria-activedescendant');
	activeSuggestion = -1;
}


function queueSuggestions() {
	closeSuggestions();
	const query = q.value.trim();
	searchDialog?.classList.toggle('has-query', query.length >= 2);
	if (query.length < 2) return;
	showSearchStatus('Hledám…');

	const controller = new AbortController();
	suggestionsRequest = controller;
	suggestionsTimer = setTimeout(async () => {
		try {
			const { ingredients, recipes } = await requestRecipes(suggestionsUrl, { q: query }, controller.signal);
			if (!controller.signal.aborted) {
				renderSuggestions([
					['Suroviny', ingredients],
					['Recepty', recipes],
				]);
			}
		} catch {
			if (!controller.signal.aborted) showSearchStatus('Návrhy se nepodařilo načíst. Zkuste hledat klávesou Enter.');
		}
	}, 220);
}

function renderSuggestions(groups) {
	suggestions.replaceChildren();
	suggestionOptions = [];
	for (const [label, items] of groups) {
		if (!items.length) continue;
		const group = document.createElement('div');
		group.setAttribute('role', 'group');
		group.setAttribute('aria-label', label);
		const title = document.createElement('div');
		title.className = 'search-suggestion-heading';
		title.setAttribute('aria-hidden', 'true');
		title.textContent = label;
		group.append(title);
		for (const item of items) {
			const option = document.createElement('a');
			option.href = item.url;
			const index = suggestionOptions.push(option) - 1;
			option.id = 'search-option-' + index;
			option.tabIndex = -1;
			option.setAttribute('role', 'option');
			option.setAttribute('aria-selected', 'false');
			option.textContent = item.title;
			if (item.photo) {
				const image = document.createElement('img');
				image.alt = '';
				image.addEventListener('error', () => image.remove(), { once: true });
				image.src = publicBase + '/' + item.photo;
				option.prepend(image);
			}
			option.addEventListener('mousedown', (event) => event.preventDefault());
			option.addEventListener('click', closeSuggestions);
			group.append(option);
		}
		suggestions.append(group);
	}
	suggestions.hidden = !suggestionOptions.length;
	showSearchStatus(suggestions.hidden ? 'Žádné návrhy. Zkuste jiný název receptu nebo suroviny.' : 'Počet návrhů: ' + suggestionOptions.length);
	q.setAttribute('aria-expanded', String(!suggestions.hidden));
	positionSuggestions();
	suggestions.scrollTop = 0;
}

searchForm.querySelector('.search-clear').addEventListener('click', () => {
	q.value = '';
	queueSuggestions();
	q.focus({ preventScroll: true });
});

q.addEventListener('input', queueSuggestions);
q.addEventListener('focus', queueSuggestions);
q.addEventListener('keydown', (event) => {
	if (event.isComposing) return;
	if (event.key === 'Enter' && activeSuggestion >= 0) {
		event.preventDefault();
		suggestionOptions[activeSuggestion].click();
		return;
	}
	if (event.key === 'Escape' && (searchDialog || suggestionsRequest || !suggestions.hidden)) {
		event.preventDefault();
		if (searchDialog) searchDialog.close();
		else closeSuggestions();
		return;
	}
	if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
	if (suggestions.hidden) {
		if (!suggestionsRequest) queueSuggestions();
		return;
	}
	event.preventDefault();
	suggestionOptions[activeSuggestion]?.setAttribute('aria-selected', 'false');
	const step = event.key === 'ArrowDown' ? 1 : -1;
	const count = suggestionOptions.length;
	activeSuggestion = activeSuggestion < 0 && step < 0 ? count - 1 : (activeSuggestion + step + count) % count;
	const option = suggestionOptions[activeSuggestion];
	option.setAttribute('aria-selected', 'true');
	q.setAttribute('aria-activedescendant', option.id);
	const optionTop = option.offsetTop;
	const optionBottom = optionTop + option.offsetHeight;
	if (optionTop < suggestions.scrollTop) suggestions.scrollTop = optionTop;
	else if (optionBottom > suggestions.scrollTop + suggestions.clientHeight) {
		suggestions.scrollTop = optionBottom - suggestions.clientHeight;
	}
});
function closeSuggestionsOutside(event) {
	if (searchDialog || searchForm.contains(event.target) || suggestions.contains(event.target)) return;
	closeSuggestions();
}

document.addEventListener('focusin', closeSuggestionsOutside);
document.addEventListener('pointerdown', closeSuggestionsOutside);
window.addEventListener('scroll', positionSuggestions, { passive: true });
window.addEventListener('resize', positionSuggestions);
window.visualViewport?.addEventListener('resize', positionSuggestions);
window.visualViewport?.addEventListener('scroll', positionSuggestions);
