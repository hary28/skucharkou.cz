(() => {
	const sort = document.querySelector('.list-search select[name="sort"]');
	sort?.addEventListener('change', () => sort.form.requestSubmit());

	const pager = document.querySelector('.search-pagination');
	const list = pager?.parentElement.querySelector('ul.accounts');
	const button = pager?.querySelector('[data-load-more]');
	if (!list || !button) return;

	button.hidden = false;
	button.addEventListener('click', async () => {
		const next = pager.querySelector('a[rel="next"]');
		if (!next || button.disabled) return;

		button.disabled = true;
		button.textContent = 'Načítám…';
		list.setAttribute('aria-busy', 'true');
		try {
			const response = await fetch(next.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
			if (!response.ok) throw new Error();

			const template = document.createElement('template');
			template.innerHTML = await response.text();
			const newPager = template.content.querySelector('.search-pagination');
			const rows = newPager?.parentElement.querySelector('ul.accounts');
			if (!rows?.children.length || Number(newPager.dataset.page) !== Number(pager.dataset.page) + 1) {
				throw new Error();
			}

			const count = rows.children.length;
			list.append(...rows.children);
			pager.dataset.page = newPager.dataset.page;
			const more = newPager.querySelector('[data-load-more]');
			if (more) more.replaceWith(button);
			pager.replaceChildren(...newPager.childNodes);
			button.textContent = 'Načíst další';
			pager.querySelector('[role="status"]').textContent = 'Počet přidaných záznamů: ' + count;
		} catch {
			button.textContent = 'Zkusit znovu';
			pager.querySelector('[role="status"]').textContent = 'Načtení se nezdařilo. Můžete použít odkaz Další.';
		} finally {
			list.removeAttribute('aria-busy');
			button.disabled = false;
		}
	});
})();
