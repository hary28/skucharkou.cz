const catalogGrid = document.querySelector('[data-catalog-favorites]');
function syncCardFavorites(container = document) {
	const saved = new Set(recipePreferences.favorites());
	for (const button of container.querySelectorAll('[data-save-slug]')) {
		const active = saved.has(button.dataset.saveSlug);
		button.classList.toggle('saved', active);
		button.setAttribute('aria-pressed', String(active));
		button.hidden = false;
	}
}

if (catalogGrid) {
	syncCardFavorites(catalogGrid);
	catalogGrid.addEventListener('click', (event) => {
		const button = event.target.closest('[data-save-slug]');
		if (!button) return;
		recipePreferences.toggleFavorite(button.dataset.saveSlug, catalogGrid.dataset.catalogFavorites);
		if (catalogGrid.dataset.savedCards) {
			const card = button.closest('.card');
			const neighbor = card.nextElementSibling || card.previousElementSibling;
			card.remove();
			if (neighbor) {
				neighbor.querySelector('[data-save-slug]').focus();
			} else {
				const status = document.getElementById('favorites-status');
				status.textContent = 'Přidejte si první recept srdíčkem.';
				status.focus();
			}
		} else {
			syncCardFavorites(catalogGrid);
		}
		updateSiteFavorites();
	});
}
