const recipeDetail = document.querySelector('[data-recipe-detail]');
const recipeSlug = recipeDetail.dataset.slug;
const saveRecipe = recipeDetail.querySelector('[data-recipe-save]');
const cover = recipeDetail.querySelector('[data-recipe-cover]');
const thumbnails = recipeDetail.querySelectorAll('[data-recipe-photo]');

if (recipeSlug) recipePreferences.visit(recipeSlug);

function refreshRecipeFavorite() {
	const saved = recipePreferences.favorites().includes(recipeSlug);
	saveRecipe.setAttribute('aria-pressed', String(saved));
}

saveRecipe?.addEventListener('click', () => {
	recipePreferences.toggleFavorite(recipeSlug, recipeDetail.dataset.favoriteUrl);
	refreshRecipeFavorite();
	updateSiteFavorites();
});
if (saveRecipe) {
	refreshRecipeFavorite();
	saveRecipe.hidden = false;
}

if (cover) {
	const zoom = recipeDetail.querySelector('.recipe-zoom');
	const gallery = document.getElementById('recipe-gallery');
	const image = gallery.querySelector('img');
	const counter = gallery.querySelector('.gallery-controls span');
	let current = 0;

	function selectPhoto(index) {
		current = index;
		const url = thumbnails[index]?.href ?? cover.src;
		cover.src = zoom.href = image.src = url;
		thumbnails.forEach((item, i) => item.setAttribute('aria-current', String(i === index)));
		if (counter) {
			const position = (index + 1) + ' z ' + thumbnails.length;
			counter.textContent = position;
			image.alt = cover.alt + ', fotografie ' + position;
			zoom.setAttribute('aria-label', 'Zvětšit fotografii receptu ' + position);
		}
	}

	thumbnails.forEach((thumbnail, index) => {
		thumbnail.addEventListener('click', (event) => {
			if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
			event.preventDefault();
			selectPhoto(index);
		});
	});

	zoom.addEventListener('click', (event) => {
		if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
		event.preventDefault();
		selectPhoto(current);
		gallery.showModal();
	});
	gallery.querySelector('[data-gallery-close]').addEventListener('click', () => gallery.close());
	gallery.addEventListener('click', (event) => {
		if (event.target === gallery) gallery.close();
	});

	if (counter) {
		const move = (step) => selectPhoto((current + step + thumbnails.length) % thumbnails.length);
		gallery.querySelector('[data-gallery-prev]').addEventListener('click', () => move(-1));
		gallery.querySelector('[data-gallery-next]').addEventListener('click', () => move(1));
		gallery.addEventListener('keydown', (event) => {
			if (event.key === 'ArrowLeft') move(-1);
			if (event.key === 'ArrowRight') move(1);
		});
	}
}

const dose = recipeDetail.querySelector('.recipe-dose');
const amounts = recipeDetail.querySelectorAll('.recipe-ingredient [data-quantity]');
const doseToggle = recipeDetail.querySelector('.recipe-dose-toggle');
if (dose && doseToggle && amounts.length) {
	const showDose = open => {
		dose.hidden = !open;
		doseToggle.setAttribute('aria-expanded', String(open));
	};
	doseToggle.hidden = false;
	doseToggle.addEventListener('click', () => showDose(dose.hidden));
	dose.addEventListener('keydown', event => {
		if (event.key === 'Escape') {
			showDose(false);
			doseToggle.focus();
		}
	});
	const servings = recipeDetail.querySelector('[data-servings]');
	const format = new Intl.NumberFormat('cs-CZ', { maximumFractionDigits: 4, useGrouping: false });
	const buttons = dose.querySelectorAll('[data-dose]');
	for (const button of buttons) {
		button.addEventListener('click', () => {
			const factor = Number(button.dataset.dose);
			for (const item of amounts) {
				const quantity = format.format(Number(item.dataset.quantity) * factor);
				item.textContent = [quantity, item.dataset.unit].filter(Boolean).join(' ');
			}
			for (const value of recipeDetail.querySelectorAll('[data-dose-value]')) {
				value.textContent = (Number(value.dataset.doseValue) * factor).toLocaleString('cs-CZ', {
					maximumFractionDigits: Number(value.dataset.decimals || 0), useGrouping: false,
				});
			}
			if (servings) {
				const count = Number(servings.dataset.servings) * factor;
				servings.textContent = format.format(count) + (Number.isInteger(count) && count >= 5 ? ' porcí' : ' porce');
			}
			for (const option of buttons) option.setAttribute('aria-pressed', String(option === button));
			const label = factor === 1 ? '' : button.textContent;
			doseToggle.querySelector('span').textContent = label;
			doseToggle.setAttribute('aria-label', 'Upravit velikost dávky' + (label ? ', nyní ' + label : ''));
			showDose(false);
			doseToggle.focus({ preventScroll: true });
			recipeDetail.querySelector('[data-dose-print]').textContent = factor === 1 ? '' : ' (' + button.textContent + ')';
		});
	}
}
