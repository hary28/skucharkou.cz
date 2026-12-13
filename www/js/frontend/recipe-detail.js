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

const printRecipe = recipeDetail.querySelector('[data-recipe-print]');
printRecipe.addEventListener('click', () => window.print());
printRecipe.hidden = false;

const shareRecipe = recipeDetail.querySelector('[data-recipe-share]');
const shareLabel = shareRecipe?.querySelector('span');
let shareTimer;

shareRecipe?.addEventListener('click', async () => {
	const url = location.origin + location.pathname;
	const title = recipeDetail.querySelector('h1').textContent.trim();
	if (navigator.share) {
		try {
			await navigator.share({ title, url });
			return;
		} catch (error) {
			if (error.name === 'AbortError') return;
		}
	}

	try {
		await navigator.clipboard.writeText(url);
		clearTimeout(shareTimer);
		shareLabel.textContent = 'Zkopírováno';
		shareTimer = setTimeout(() => {
			shareLabel.textContent = 'Sdílet';
		}, 2500);
	} catch {
		window.prompt('Zkopírujte odkaz na recept', url);
	}
});
if (shareRecipe) shareRecipe.hidden = false;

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
