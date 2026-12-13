const siteHeader = document.querySelector('.site-header');
const siteMenu = document.getElementById('menu');
const siteMenuButton = document.getElementById('burger');

const categoryDesktop = window.matchMedia('(min-width: 1111px)');
const categoryTrigger = siteHeader.querySelector('[data-category-trigger]');

function buildCategoryTabs() {
	const list = document.createElement('div');
	list.setAttribute('role', 'tablist');
	list.setAttribute('aria-label', 'Kategorie receptů');
	const panels = Array.from(siteMenu.querySelectorAll('.category-options'));
	const tabs = panels.map((panel, index) => {
		const summary = panel.previousElementSibling;
		const tab = document.createElement('button');
		tab.type = 'button';
		tab.id = 'category-tab-' + index;
		tab.textContent = summary.dataset.tab || summary.textContent;
		tab.setAttribute('role', 'tab');
		panel.id = 'category-panel-' + index;
		panel.setAttribute('role', 'tabpanel');
		panel.setAttribute('aria-labelledby', tab.id);
		tab.setAttribute('aria-controls', panel.id);
		tab.addEventListener('click', () => select(index));
		tab.addEventListener('keydown', (event) => {
			const targets = {
				ArrowLeft: (index + tabs.length - 1) % tabs.length,
				ArrowRight: (index + 1) % tabs.length,
				Home: 0,
				End: tabs.length - 1
			};
			if (!(event.key in targets)) return;
			event.preventDefault();
			select(targets[event.key]);
		});
		list.append(tab);
		return tab;
	});

	function select(active) {
		tabs.forEach((tab, index) => {
			tab.setAttribute('aria-selected', String(index === active));
			tab.tabIndex = index === active ? 0 : -1;
			panels[index].hidden = index !== active;
		});
		siteMenu.scrollTop = 0;
		tabs[active].focus({ preventScroll: true });
	}

	siteMenu.replaceChildren(list, ...panels);
	if (tabs.length) select(0);
}

categoryDesktop.addEventListener('change', closeSiteMenu);

function closeSiteMenu() {
	if (categoryTrigger) categoryTrigger.setAttribute('aria-expanded', 'false');
	siteMenu.hidden = true;
	siteMenuButton.setAttribute('aria-expanded', 'false');
}

function openSiteMenu(name, html) {
	if (!siteMenu.hidden && siteMenu.dataset.name === name) {
		closeSiteMenu();
		return;
	}
	siteMenu.innerHTML = html;
	siteMenu.dataset.name = name;
	siteMenu.scrollTop = 0;
	siteMenu.hidden = false;
	if (categoryTrigger) categoryTrigger.setAttribute('aria-expanded', String(name === 'groups'));
	if (name === 'groups' && categoryDesktop.matches) buildCategoryTabs();
	siteMenuButton.setAttribute('aria-expanded', String(!categoryDesktop.matches));
	if (name === 'groups' && !categoryDesktop.matches) siteMenu.querySelector('summary')?.focus();
}

document.addEventListener('focusin', ({ target }) => {
	if (siteMenu.hidden || siteMenu.contains(target) || siteMenuButton.contains(target) || categoryTrigger?.contains(target)) return;
	closeSiteMenu();
});

siteMenuButton.addEventListener('click', () => {
	if (!siteMenu.hidden) {
		closeSiteMenu();
		return;
	}
	openSiteMenu('mobile', siteHeader.querySelector('nav').innerHTML);
});

document.addEventListener('click', (event) => {
	const categoryMenu = document.getElementById('category-menu');
	if (event.target.closest('[data-category-trigger]') && categoryMenu && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
		event.preventDefault();
		openSiteMenu('groups', categoryMenu.innerHTML);
		return;
	}
	if (siteMenuButton.contains(event.target) || siteMenu.contains(event.target) && event.target.closest('summary, [role=tablist]')) return;
	closeSiteMenu();
});

document.addEventListener('keydown', (event) => {
	if (event.key === 'Escape' && !siteMenu.hidden) {
		closeSiteMenu();
		(categoryDesktop.matches ? categoryTrigger : siteMenuButton).focus();
	}
});

function updateSiteFavorites() {
	const count = recipePreferences.favorites().length;
	const link = siteHeader.querySelector('#fav');
	const badge = link.querySelector('[data-favorite-count]');
	link.classList.toggle('has-favorites', count > 0);
	link.setAttribute('aria-label', count ? count + ' – Oblíbené recepty' : 'Oblíbené recepty');
	badge.hidden = count === 0;
	badge.textContent = count > 0 ? String(count) : '';
}

updateSiteFavorites();
