const featured = [...document.querySelectorAll('#hero article')];

featured.forEach((slide, index) => {
	const slider = slide.querySelector('.slider');
	if (!slider) return;
	slider.hidden = false;
	slider.addEventListener('click', (event) => {
		const button = event.target.closest('[data-step]');
		if (!button) return;
		const step = Number(button.dataset.step);
		const next = featured[(index + step + featured.length) % featured.length];
		slide.hidden = slide.nextElementSibling.hidden = true;
		next.hidden = next.nextElementSibling.hidden = false;
		next.querySelector('[data-step="' + step + '"]').focus({ preventScroll: true });
	});
});

byId('pantry').addEventListener('click', fridge);
byId('guide').addEventListener('click', quiz);

function openHomeDialog() {
	if (location.hash === '#pantry') fridge();
	if (location.hash === '#guide') quiz();
}

window.addEventListener('hashchange', openHomeDialog);
detail.addEventListener('close', () => {
	if (location.hash === '#pantry' || location.hash === '#guide') {
		history.replaceState(null, '', location.pathname + location.search);
	}
});
openHomeDialog();
