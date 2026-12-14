async function loadStoredCards() {
	const recent = byId('recent');
	const saved = document.querySelector('[data-saved-cards]');
	if (!recent && !saved) return;

	const grid = saved || recent.querySelector('.grid');
	const endpoint = saved ? saved.dataset.savedCards : recent.dataset.recentCards;
	const slugs = saved ? recipePreferences.favorites() : recipePreferences.recent();
	const status = byId('favorites-status');
	const placeholder = byId('favorite-placeholder');
	if (saved && slugs.length) {
		saved.setAttribute('aria-busy', 'true');
		status.textContent = 'Načítám oblíbené recepty…';
		if (placeholder) {
			for (let i = 0; i < Math.min(slugs.length, 8); i++) {
				saved.append(placeholder.content.cloneNode(true));
			}
		}
	}
	function clearLoading() {
		if (!saved?.hasAttribute('aria-busy')) return;
		saved.querySelectorAll('.favorite-placeholder').forEach(item => item.remove());
		status.textContent = '';
		saved.removeAttribute('aria-busy');
	}
	try {
		for (let start = 0; start < slugs.length; start += 50) {
			const batch = slugs.slice(start, start + 50);
			const items = await requestRecipes(endpoint, { slugs: batch.join(',') });
			const cards = new Map(items.map(({ slug, html }) => [slug, html]));
			clearLoading();
			grid.insertAdjacentHTML('beforeend', batch.map(slug => cards.get(slug)).join(''));
			syncCardFavorites(grid);
		}
		if (recent) recent.hidden = !grid.children.length;
		if (status) status.textContent = grid.children.length ? '' : 'Přidejte si první recept srdíčkem.';
	} catch {
		clearLoading();
		if (status) status.textContent = 'Recepty se nepodařilo načíst. Zkuste obnovit stránku.';
	}
}

loadStoredCards();
