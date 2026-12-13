(() => {
	const form = document.querySelector('[data-unit-order-form]');
	const list = document.querySelector('[data-unit-order-list]');
	const status = document.querySelector('[data-unit-order-status]');
	if (!form || !list || !status) return;

	const rows = () => Array.from(list.querySelectorAll('[data-unit-code]:not([inert])'));
	let savedOrder = rows().map((row) => row.dataset.unitCode);
	let hideStatus;

	function showStatus(message, failed = false) {
		clearTimeout(hideStatus);
		status.classList.toggle('alert-danger', failed);
		status.classList.toggle('alert-success', !failed);
		status.textContent = message;
		status.hidden = false;
		if (!failed)
			hideStatus = setTimeout(() => {
				status.hidden = true;
			}, 2500);
	}

	list.addEventListener('admin-reordered', async () => {
		const order = rows().map((row) => row.dataset.unitCode);
		const present = new Set(order);
		savedOrder = savedOrder.filter((code) => present.has(code));
		if (order.every((code, index) => code === savedOrder[index])) return;

		list.dataset.sortBusy = '';
		list.setAttribute('aria-busy', 'true');
		const data = new FormData(form);
		data.set('order', JSON.stringify(order));
		try {
			const response = await fetch(form.action, {
				method: 'POST',
				mode: 'same-origin',
				headers: { 'X-Requested-With': 'XMLHttpRequest' },
				body: new URLSearchParams(data),
			});
			const result = await response.json();
			if (!response.ok || result.saved !== true) {
				throw new Error(result.message || 'Pořadí jednotek se nepodařilo uložit.');
			}
			savedOrder = order;
			showStatus('Pořadí jednotek bylo uloženo.');
		} catch (error) {
			const currentRows = new Map(rows().map((row) => [row.dataset.unitCode, row]));
			const focus = list.contains(document.activeElement) ? document.activeElement : null;
			for (const code of savedOrder) {
				if (currentRows.has(code)) list.append(currentRows.get(code));
			}
			focus?.focus({ preventScroll: true });
			showStatus(
				error instanceof SyntaxError || error instanceof TypeError
					? 'Uložení pořadí se nepodařilo ověřit.'
					: error.message,
				true,
			);
		} finally {
			delete list.dataset.sortBusy;
			list.removeAttribute('aria-busy');
		}
	});
})();
