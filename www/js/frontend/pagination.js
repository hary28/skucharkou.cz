(() => {
	const pager = document.querySelector('.catalog-pages');
	const selector = catalogGrid ? '[data-catalog-favorites]' : '[data-ingredient-list], [data-article-list]';
	const list = document.querySelector(selector);
	const next = pager?.querySelector('[rel="next"]');
	if (!next || !list) return;

	const status = pager.querySelector('[role="status"]');
	next.addEventListener('click', async (event) => {
		if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
		event.preventDefault();
		if (list.hasAttribute('aria-busy')) return;
		list.setAttribute('aria-busy', 'true');
		next.setAttribute('aria-disabled', 'true');
		status.textContent = 'Načítám…';
		try {
			const response = await fetch(next.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
			if (!response.ok) throw new Error();
			const template = document.createElement('template');
			template.innerHTML = await response.text();
			const page = template.content.querySelector('.catalog-pages');
			const incoming = template.content.querySelector(selector);
			if (!incoming?.children.length || Number(page?.dataset.page) !== Number(pager.dataset.page) + 1) {
				throw new Error();
			}
			if (catalogGrid) syncCardFavorites(incoming);
			const firstLink = incoming.querySelector('a[href]');
			list.append(...incoming.children);
			if (firstLink && document.activeElement === next) {
				firstLink.focus({ preventScroll: true });
				firstLink.scrollIntoView({ block: 'start', behavior: 'instant' });
			}
			pager.dataset.page = page.dataset.page;
			pager.querySelector('.catalog-numbers').replaceWith(page.querySelector('.catalog-numbers'));
			status.textContent = page.querySelector('[role="status"]').textContent.trim();
			const following = page.querySelector('[rel="next"]');
			if (following) {
				next.href = new URL(following.getAttribute('href'), response.url).href;
				next.querySelector('span').textContent = 'Zobrazit další';
			} else {
				next.remove();
			}
		} catch {
			status.textContent = 'Načtení se nezdařilo.';
			next.querySelector('span').textContent = 'Zkusit znovu';
		} finally {
			list.removeAttribute('aria-busy');
			next.removeAttribute('aria-disabled');
		}
	});
})();
