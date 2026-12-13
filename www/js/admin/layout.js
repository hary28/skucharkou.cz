const themeButton = document.querySelector('[data-theme-toggle]');
if (themeButton) window.adminTheme?.bind(themeButton);

const bootstrapUI = AdminBootstrap;

const menuToggle = document.querySelector('[data-admin-menu-toggle]');
if (menuToggle) {
	const sidebar = document.getElementById(menuToggle.getAttribute('aria-controls'));
	const layout = sidebar.closest('.admin-layout');
	function setMenu(open) {
		sidebar.toggleAttribute('data-open', open);
		menuToggle.setAttribute('aria-expanded', String(open));
	}
	menuToggle.addEventListener('click', () => {
		const open = !sidebar.hasAttribute('data-open');
		setMenu(open);
		if (open) sidebar.querySelector('a')?.focus({ preventScroll: true });
	});
	document.addEventListener('click', (event) => {
		if (sidebar.hasAttribute('data-open') && !sidebar.contains(event.target) && !menuToggle.contains(event.target)) setMenu(false);
	});
	document.addEventListener('focusin', (event) => {
		if (sidebar.hasAttribute('data-open') && !sidebar.contains(event.target) && event.target !== menuToggle) setMenu(false);
	});
	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && sidebar.hasAttribute('data-open') && menuToggle.offsetWidth) {
			setMenu(false);
			menuToggle.focus();
		}
	});
	layout.setAttribute('data-menu-ready', '');
	menuToggle.hidden = false;
}

const searchDialog = document.querySelector('[data-admin-search]');
if (bootstrapUI && searchDialog) initializeAdminSearch(searchDialog);

const accountToggle = document.querySelector('[data-admin-account]');
const editorDialog = document.querySelector('[data-admin-editor]');
if (bootstrapUI && editorDialog) initializeAdminEditor(editorDialog);

// Capture dynamic recipe rows after the photo and rich-text editors have initialized.
const pageEditor = document.querySelector('.recipe-editor-form, .article-form form');
if (pageEditor) queueMicrotask(() => {
	function snapshot() {
		const fields = pageEditor.querySelectorAll('input:not([type="search"]), textarea, select, .ql-editor');
		return JSON.stringify(Array.from(fields, (field) => {
			if (field.type === 'checkbox') return field.checked;
			if (field.classList.contains('ql-editor')) return field.innerHTML;
			return field.value;
		}));
	}

	const initial = snapshot();
	function warnOnExit(event) {
		if (snapshot() === initial) return;
		event.preventDefault();
		event.returnValue = true;
	}

	window.addEventListener('beforeunload', warnOnExit);
	window.addEventListener('pageshow', () => window.addEventListener('beforeunload', warnOnExit));
	document.addEventListener('submit', (event) => {
		if (event.defaultPrevented) return;
		if (event.target === pageEditor || event.target.closest('[data-recipe-delete-confirm]')) {
			window.removeEventListener('beforeunload', warnOnExit);
		}
	});
});
