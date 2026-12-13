const recipePreferences = (() => {
	const memory = new Map();

	function recordFavorite(slug, endpoint) {
		if (!endpoint) return;
		fetch(endpoint, {
			method: 'POST',
			headers: { 'X-Requested-With': 'XMLHttpRequest' },
			body: new URLSearchParams({ slug }),
			keepalive: true,
		}).catch(() => {
			// The recipe stays saved locally if the count cannot be recorded.
		});
	}

	function read(key) {
		if (memory.has(key)) return memory.get(key);
		try {
			const values = JSON.parse(localStorage.getItem(key) ?? '[]');
			if (!Array.isArray(values)) return [];
			return values.filter((slug) => typeof slug === 'string');
		} catch {
			return [];
		}
	}

	function write(key, values) {
		memory.set(key, values);
		try {
			localStorage.setItem(key, JSON.stringify(values));
		} catch {
			// The current page can still use the in-memory values.
		}
	}

	const favorites = () => read('recipeFavorites');
	const recent = () => read('recipeHistory');
	return {
		favorites,
		recent,
		toggleFavorite(slug, endpoint) {
			const saved = favorites();
			const adding = !saved.includes(slug);
			write('recipeFavorites', adding ? [...saved, slug] : saved.filter((item) => item !== slug));
			if (adding) recordFavorite(slug, endpoint);
		},
		visit(slug) {
			write('recipeHistory', [slug, ...recent().filter((item) => item !== slug)].slice(0, 4));
		},
	};
})();
