const siteHeader = document.querySelector('.site-header');
const siteMenu = document.getElementById('menu');
const siteMenuButton = document.getElementById('burger');

const articleTags = document.querySelector('.article-tags');
const currentTag = articleTags?.querySelector('[aria-current="page"]');
if (currentTag && articleTags.scrollWidth > articleTags.clientWidth) {
	articleTags.scrollLeft = currentTag.getBoundingClientRect().left - articleTags.getBoundingClientRect().left
		- (articleTags.clientWidth - currentTag.offsetWidth) / 2;
}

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

const mobileMenu = document.getElementById('mobile-menu');
const mobileNav = mobileMenu.querySelector('nav');
const mobileGroups = document.getElementById('mobile-groups');
const menuBack = mobileMenu.querySelector('[data-menu-back]');
const menuCategories = mobileMenu.querySelector('[data-menu-categories]');
const categoryMenu = document.getElementById('category-menu');
menuCategories.hidden = !categoryMenu;

function showMobileGroups(show) {
	if (show && !mobileGroups.childElementCount) {
		mobileGroups.append(categoryMenu.content.cloneNode(true));
	}
	mobileGroups.hidden = menuBack.hidden = !show;
	mobileNav.hidden = show;
	mobileMenu.querySelector('h2').textContent = show ? 'Kategorie' : 'Menu';
	if (show) mobileGroups.scrollTop = 0;
	if (mobileMenu.open) (show ? menuBack : menuCategories).focus({ preventScroll: true });
}

siteMenuButton.addEventListener('click', () => {
	showMobileGroups(false);
	mobileMenu.showModal();
	siteMenuButton.setAttribute('aria-expanded', 'true');
});
menuCategories.addEventListener('click', () => showMobileGroups(true));
menuBack.addEventListener('click', () => showMobileGroups(false));
mobileMenu.querySelector('[data-menu-close]').addEventListener('click', () => mobileMenu.close());
mobileMenu.addEventListener('close', () => siteMenuButton.setAttribute('aria-expanded', 'false'));
mobileMenu.addEventListener('click', event => {
	if (event.target.closest('a')) {
		mobileMenu.close();
	} else if (event.target === mobileMenu) {
		const rect = mobileMenu.getBoundingClientRect();
		if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) {
			mobileMenu.close();
		}
	}
});

categoryDesktop.addEventListener('change', closeSiteMenu);

function closeSiteMenu() {
	if (mobileMenu.open) mobileMenu.close();
	categoryTrigger.setAttribute('aria-expanded', 'false');
	siteMenu.hidden = true;
}

document.addEventListener('focusin', ({ target }) => {
	if (siteMenu.hidden || siteMenu.contains(target) || categoryTrigger.contains(target)) return;
	closeSiteMenu();
});

document.addEventListener('click', event => {
	if (!categoryDesktop.matches) return;
	if (categoryTrigger.contains(event.target) && categoryMenu && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
		event.preventDefault();
		if (!siteMenu.hidden) {
			closeSiteMenu();
			return;
		}
		siteMenu.replaceChildren(categoryMenu.content.cloneNode(true));
		siteMenu.dataset.name = 'groups';
		siteMenu.hidden = false;
		categoryTrigger.setAttribute('aria-expanded', 'true');
		buildCategoryTabs();
		return;
	}
	if (!siteMenu.contains(event.target) || !event.target.closest('[role=tablist]')) closeSiteMenu();
});

document.addEventListener('keydown', event => {
	if (event.key === 'Escape' && !siteMenu.hidden) {
		closeSiteMenu();
		categoryTrigger.focus({ preventScroll: true });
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
