(() => {
	const banner = document.getElementById('cookie-banner');
	const dialog = document.getElementById('cookie-settings');
	if (!banner || !dialog) return;

	const key = 'skConsentV1';
	const id = 'G-45CCK52004';
	const checkbox = document.getElementById('cookie-analytics');
	let loaded = false;
	let timer;

	function readChoice() {
		try {
			const stored = JSON.parse(localStorage.getItem(key));
			if (stored && typeof stored.analytics === 'boolean' &&
				Number.isFinite(stored.until) && stored.until > Date.now()) return stored;
		} catch {
			// Without storage, keep analytics off until an explicit choice.
		}
		return null;
	}

	let choice = readChoice();
	const allowed = () => choice?.analytics === true && choice.until > Date.now();

	function clearAnalytics() {
		for (const cookie of document.cookie.split(';')) {
			const name = cookie.trim().split('=')[0];
			if (!/^_ga(_[a-z0-9]+)?$/i.test(name)) continue;
			document.cookie = name + '=; Max-Age=0; Path=/';
			if (location.hostname === 'www.skucharkou.cz') {
				document.cookie = name + '=; Max-Age=0; Path=/; Domain=skucharkou.cz';
				document.cookie = name + '=; Max-Age=0; Path=/; Domain=www.skucharkou.cz';
			}
		}
	}

	function reserveBannerSpace() {
		const space = banner.hidden ? 0 : Math.ceil(innerHeight - banner.getBoundingClientRect().top) + 10;
		document.documentElement.style.setProperty('--cookie-space', space + 'px');
	}

	new ResizeObserver(reserveBannerSpace).observe(banner);
	document.addEventListener('focusin', ({ target }) => {
		if (banner.hidden || banner.contains(target) || target.closest('dialog') || target.id === 'content') return;
		requestAnimationFrame(() => {
			if (banner.hidden || target !== document.activeElement) return;
			const rect = target.getBoundingClientRect();
			const overlap = rect.bottom + 8 - banner.getBoundingClientRect().top;
			if (overlap > 0) window.scrollBy({ top: Math.min(overlap, rect.top - 8), behavior: 'instant' });
		});
	});

	function apply() {
		clearTimeout(timer);
		banner.hidden = choice !== null || !!document.querySelector('.cookie-policy');
		reserveBannerSpace();
		if (choice) {
			timer = setTimeout(sync, Math.min(2147483647, Math.max(0, choice.until - Date.now())));
		}
		if (!allowed()) {
			window['ga-disable-' + id] = true;
			clearAnalytics();
			if (loaded) location.reload();
			return;
		}
		if (loaded || location.hostname !== 'www.skucharkou.cz' || document.querySelector('.recipe-preview-notice')) return;
		loaded = true;
		window['ga-disable-' + id] = false;
		window.dataLayer = window.dataLayer || [];
		window.gtag = function () {
			window.dataLayer.push(arguments);
		};
		window.gtag('consent', 'default', {
			analytics_storage: 'denied',
			ad_storage: 'denied',
			ad_user_data: 'denied',
			ad_personalization: 'denied',
		});
		window.gtag('consent', 'update', { analytics_storage: 'granted' });
		window.gtag('js', new Date());
		const script = document.createElement('script');
		script.async = true;
		script.src = 'https://www.googletagmanager.com/gtm.js?id=' + id;
		document.head.appendChild(script);
	}

	function sync() {
		choice = readChoice();
		apply();
	}

	function save(analytics) {
		const expiry = new Date();
		expiry.setMonth(expiry.getMonth() + 6);
		choice = { analytics, until: expiry.getTime() };
		try {
			localStorage.setItem(key, JSON.stringify(choice));
		} catch {
			// Keep the choice in memory for the current page.
		}
		dialog.close();
		apply();
	}

	document.querySelectorAll('[data-cookie-settings]').forEach((button) => {
		button.hidden = false;
		button.addEventListener('click', () => {
			checkbox.checked = allowed();
			dialog.showModal();
		});
	});
	document.querySelectorAll('[data-cookie-choice]').forEach((button) => {
		button.addEventListener('click', () => save(button.dataset.cookieChoice === 'yes'));
	});
	document.getElementById('cookie-save').addEventListener('click', () => save(checkbox.checked));
	window.addEventListener('storage', (event) => {
		if (event.key === key || event.key === null) sync();
	});
	window.addEventListener('pageshow', (event) => {
		if (event.persisted) sync();
	});
	try {
		localStorage.removeItem('recipeFavoriteVisitor');
	} catch {
		// Older versions stored a visitor ID. It is no longer used.
	}
	apply();
})();
