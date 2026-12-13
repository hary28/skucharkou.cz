for (const root of document.querySelectorAll('[data-admin-sort]')) {
	let drag;
	let scrollFrame;

	function updateButtons() {
		const items = Array.from(root.querySelectorAll('[data-sort-item]'));
		for (const [index, item] of items.entries()) {
			item.querySelector('[data-sort-move="-1"]').setAttribute('aria-disabled', String(index === 0));
			item
				.querySelector('[data-sort-move="1"]')
				.setAttribute('aria-disabled', String(index === items.length - 1));
		}
	}

	new MutationObserver((records) => {
		if (
			records.some(
				({ target }) =>
					target.nodeType === Node.ELEMENT_NODE &&
					target.matches('[data-sort-list], [data-procedure-sections]'),
			)
		)
			updateButtons();
	}).observe(root, { subtree: true, childList: true });
	updateButtons();

	function move(item, anchor, after = false) {
		if (anchor.matches('[data-sort-list]')) anchor.append(item);
		else anchor.insertAdjacentElement(after ? 'afterend' : 'beforebegin', item);
		root.dispatchEvent(new Event('admin-reordered'));
	}

	root.addEventListener('click', (event) => {
		const button = event.target.closest('[data-sort-move]');
		if (
			drag ||
			root.hasAttribute('data-sort-busy') ||
			!button ||
			button.getAttribute('aria-disabled') === 'true'
		)
			return;
		const item = button.closest('[data-sort-item]');
		const items = Array.from(root.querySelectorAll('[data-sort-item]'));
		const direction = Number(button.dataset.sortMove);
		const anchor = items[items.indexOf(item) + direction];
		if (!anchor) return;
		move(item, anchor, direction > 0);
		button.focus({ preventScroll: true });
		button.scrollIntoView({ block: 'nearest' });
	});

	function placePlaceholder(x, y) {
		const { placeholder } = drag;
		const hit = document.elementFromPoint(x, y);
		const item = hit?.closest('[data-sort-item]');
		const list = hit?.closest('[data-sort-list]');
		if (!list || !root.contains(list)) return false;
		if (!item) {
			if (!list.querySelector('[data-sort-item]:not([hidden])')) list.append(placeholder);
			return placeholder.parentElement === list;
		}
		const rect = item.getBoundingClientRect();
		const grid = list.matches('[data-photo-list]');
		const after = grid ? x > rect.left + rect.width / 2 : y > rect.top + rect.height / 2;
		if (placeholder !== (after ? item.nextElementSibling : item.previousElementSibling)) {
			item.insertAdjacentElement(after ? 'afterend' : 'beforebegin', placeholder);
		}
		return true;
	}

	function autoScroll() {
		if (!drag) return;
		const top = 96;
		const bottom = innerHeight - 96;
		const speed =
			drag.y < top
				? Math.max(-18, (drag.y - top) / 4)
				: drag.y > bottom
					? Math.min(18, (drag.y - bottom) / 4)
					: 0;
		if (speed) {
			window.scrollBy(0, speed);
			placePlaceholder(drag.x, drag.y);
		}
		scrollFrame = requestAnimationFrame(autoScroll);
	}

	root.addEventListener('pointerdown', (event) => {
		const grip = event.target.closest('[data-sort-grip]');
		if (!grip || drag || root.hasAttribute('data-sort-busy') || !event.isPrimary || event.button !== 0)
			return;
		const item = grip.closest('[data-sort-item]');
		drag = { item, id: event.pointerId, x: event.clientX, y: event.clientY };
		root.setPointerCapture(event.pointerId);
		event.preventDefault();
	});

	root.addEventListener('pointermove', (event) => {
		if (event.pointerId !== drag?.id) return;
		if (!drag.placeholder) {
			if (Math.hypot(event.clientX - drag.x, event.clientY - drag.y) < 5) return;
			const placeholder = document.createElement(drag.item.localName);
			placeholder.dataset.sortPlaceholder = '';
			placeholder.setAttribute('aria-hidden', 'true');
			placeholder.style.blockSize = drag.item.getBoundingClientRect().height + 'px';
			placeholder.textContent = 'Pustit sem';
			drag.item.before(placeholder);
			drag.item.hidden = true;
			drag.placeholder = placeholder;
			scrollFrame = requestAnimationFrame(autoScroll);
		}
		drag.x = event.clientX;
		drag.y = event.clientY;
		placePlaceholder(drag.x, drag.y);
	});

	function finish(drop) {
		const { item, placeholder, id } = drag;
		drag = null;
		if (root.hasPointerCapture(id)) root.releasePointerCapture(id);
		if (!placeholder) return;
		cancelAnimationFrame(scrollFrame);
		item.hidden = false;
		if (drop) {
			placeholder.replaceWith(item);
			root.dispatchEvent(new Event('admin-reordered'));
		} else {
			placeholder.remove();
		}
	}

	for (const event of ['pointerup', 'pointercancel', 'lostpointercapture']) {
		root.addEventListener(event, (pointer) => {
			if (pointer.pointerId !== drag?.id) return;
			finish(event === 'pointerup' && drag.placeholder && placePlaceholder(pointer.clientX, pointer.clientY));
		});
	}

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && drag) finish(false);
	});
}
