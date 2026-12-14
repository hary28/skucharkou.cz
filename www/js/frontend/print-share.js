(() => {
	const detail = document.querySelector('.article-detail, [data-recipe-detail]');
	if (!detail) return;
	const printButton = detail.querySelector('[data-recipe-print]');
	printButton.addEventListener('click', () => window.print());
	printButton.hidden = false;

	const shareButton = detail.querySelector('[data-recipe-share]');
	const shareLabel = shareButton?.querySelector('span');
	let shareTimer;

	shareButton?.addEventListener('click', async () => {
		const url = document.querySelector('link[rel="canonical"]')?.href || location.origin + location.pathname;
		const title = detail.querySelector('h1').textContent.trim();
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
			window.prompt('Zkopírujte odkaz', url);
		}
	});
	if (shareButton) shareButton.hidden = false;
})();
