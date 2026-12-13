window.adminTheme = (() => {
	const root = document.documentElement;
	const system = matchMedia('(prefers-color-scheme: dark)');
	const key = 'skucharkou-admin-theme';
	let preference = null;
	try {
		preference = localStorage.getItem(key);
	} catch {
		// Private or restricted storage can leave theme selection in memory.
	}

	function apply() {
		const theme = preference === 'dark' || (preference !== 'light' && system.matches) ? 'dark' : 'light';
		root.dataset.adminTheme = theme;
		root.dataset.bsTheme = theme;
	}

	apply();
	return {
		bind(button) {
			function updateButton() {
				const dark = root.dataset.adminTheme === 'dark';
				button.title = dark ? 'Světlý režim' : 'Tmavý režim';
				button.setAttribute('aria-label', button.title);
			}
			button.addEventListener('click', () => {
				preference = root.dataset.adminTheme === 'dark' ? 'light' : 'dark';
				try {
					localStorage.setItem(key, preference);
				} catch {
					// The current page still uses the selected theme.
				}
				apply();
				updateButton();
			});
			system.addEventListener('change', () => {
				apply();
				updateButton();
			});
			updateButton();
			button.hidden = false;
		},
	};
})();
