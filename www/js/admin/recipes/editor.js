(() => {
	const form = document.querySelector('.recipe-editor-form');
	const save = form?.querySelector('[name="save"]');
	if (!save) return;

	const tabs = document.querySelector('.recipe-editor-nav');
	const sections = Array.from(tabs.querySelectorAll('a'), (link) => ({
		link,
		section: document.getElementById(link.hash.slice(1)),
	}));
	function markSection() {
		const edge = tabs.getBoundingClientRect().bottom + 24;
		const atEnd = window.scrollY + innerHeight >= document.documentElement.scrollHeight - 2;
		let current = sections[0];
		for (const item of sections) {
			if (!item.section.hidden && (atEnd || item.section.getBoundingClientRect().top <= edge)) current = item;
		}
		if (current.link.hasAttribute('aria-current')) return;
		tabs.querySelector('[aria-current]')?.removeAttribute('aria-current');
		current.link.setAttribute('aria-current', 'location');
	}
	window.addEventListener('scroll', markSection, { passive: true });
	window.addEventListener('resize', markSection);
	markSection();

	const key = 'skucharkou-recipe-scroll';
	const page = location.pathname;
	let submitting = false;
	let previous;

	try {
		previous = JSON.parse(sessionStorage.getItem(key));
		sessionStorage.removeItem(key);
	} catch {
		// Saving works with storage disabled.
	}

	const status = form.querySelector('[data-recipe-save-status]');
	if (status) {
		if (previous?.page === page) {
			window.addEventListener('load', () => window.scrollTo(0, previous.y), { once: true });
		}
		window.setTimeout(() => {
			status.hidden = true;
		}, 10_000);
	}

	form.addEventListener('submit', (event) => {
		if (event.defaultPrevented) return;
		if (submitting) {
			event.preventDefault();
			return;
		}
		submitting = true;
		try {
			sessionStorage.setItem(key, JSON.stringify({ page, y: window.scrollY }));
		} catch {
			// The recipe can still be submitted normally.
		}
	});

	document.addEventListener('keydown', (event) => {
		if (
			!(event.ctrlKey || event.metaKey) ||
			event.altKey ||
			event.shiftKey ||
			event.key.toLowerCase() !== 's'
		)
			return;
		event.preventDefault();
		if (!event.repeat && !submitting && !document.querySelector('.modal.show')) form.requestSubmit(save);
	});

	window.addEventListener('pageshow', (event) => {
		if (event.persisted) submitting = false;
	});
})();
