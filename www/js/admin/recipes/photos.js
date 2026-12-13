(() => {
	const plan = document.getElementById('recipe-photo-plan');
	const gallery = document.getElementById('recipe-photos');
	if (!plan || !gallery || typeof DataTransfer !== 'function') return;

	const list = gallery.querySelector('[data-photo-list]');
	const drop = gallery.querySelector('[data-photo-drop]');
	const input = drop.querySelector('input[type="file"]');
	const status = gallery.querySelector('[data-photo-status]');
	const template = gallery.querySelector('[data-photo-card]');
	const pending = gallery.querySelector('[data-photo-pending]');
	const removedCount = pending.querySelector('[data-photo-removed-count]');
	const confirm = document.querySelector('[data-photo-confirm]');
	const confirmModal = bootstrapUI.Modal.getOrCreateInstance(confirm);
	const saved = new Map(Array.from(list.children, (card) => [card.dataset.photoKey, card]));
	const removed = new Set();
	const files = new Map();
	let removing;
	let photoFocus;

	function syncGallery() {
		const transfer = new DataTransfer();
		const order = Array.from(list.querySelectorAll(':scope > [data-sort-item]'), (card, index) => {
			card.querySelector('[data-photo-remove]').setAttribute('aria-label', `Odebrat fotografii ${index + 1}`);
			card.toggleAttribute('data-photo-cover', index === 0);
			if (card.dataset.photoKey) return card.dataset.photoKey;
			const key = `u${transfer.items.length}`;
			transfer.items.add(files.get(card).file);
			return key;
		});
		input.files = transfer.files;
		plan.value = JSON.stringify({ order, removed: Array.from(removed) });
		pending.hidden = removed.size === 0;
		removedCount.textContent = `Odebrané fotografie: ${removed.size}. Změna se projeví po uložení.`;
	}

	function addFiles(selected) {
		const messages = [];
		const limit = Number(input.dataset.maxFiles) || Infinity;
		const maxSize = Number(input.dataset.maxSize);
		for (const file of selected) {
			if (files.size >= limit) {
				messages.push(`Při jednom uložení lze přidat nejvýše ${limit} fotografií.`);
				break;
			}
			if (
				!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) &&
				(file.type || !/\.(jpe?g|png|webp)$/i.test(file.name))
			) {
				messages.push(`${file.name}: vyberte obrázek JPG, PNG nebo WebP.`);
				continue;
			}
			if (file.size > maxSize) {
				messages.push(`${file.name}: soubor je příliš velký.`);
				continue;
			}
			const card = template.content.firstElementChild.cloneNode(true);
			const url = URL.createObjectURL(file);
			const img = card.querySelector('img');
			img.src = url;
			img.alt = file.name;
			img.title = file.name;
			files.set(card, { file, url });
			list.append(card);
		}
		syncGallery();
		status.textContent = messages.join(' ') || `Nové fotografie k uložení: ${files.size}.`;
	}

	input.addEventListener('change', () => addFiles(Array.from(input.files)));
	drop.addEventListener('dragover', (event) => {
		if (!event.dataTransfer.types.includes('Files')) return;
		event.preventDefault();
		event.dataTransfer.dropEffect = 'copy';
		drop.dataset.dropActive = '';
	});
	drop.addEventListener('dragleave', (event) => {
		if (!drop.contains(event.relatedTarget)) delete drop.dataset.dropActive;
	});
	drop.addEventListener('drop', (event) => {
		if (!event.dataTransfer.files.length) return;
		event.preventDefault();
		delete drop.dataset.dropActive;
		addFiles(Array.from(event.dataTransfer.files));
	});

	list.addEventListener('click', (event) => {
		const button = event.target.closest('[data-photo-remove]');
		if (!button || !confirmModal) return;
		removing = button.closest('[data-sort-item]');
		photoFocus = button;
		confirm.querySelector('[data-photo-confirm-message]').textContent = removing.dataset.photoKey
			? 'Fotografie se z receptu odstraní po uložení změn.'
			: 'Fotografie se odebere z připravených souborů.';
		confirmModal.show(button);
	});
	confirm.addEventListener('shown.bs.modal', () =>
		confirm.querySelector('[data-bs-dismiss="modal"]').focus(),
	);
	confirm.addEventListener('hidden.bs.modal', () => photoFocus?.focus());
	confirm.querySelector('[data-photo-confirm-remove]').addEventListener('click', () => {
		const card = removing;
		const next = card.nextElementSibling ?? card.previousElementSibling;
		if (card.dataset.photoKey) removed.add(card.dataset.photoKey);
		else {
			URL.revokeObjectURL(files.get(card).url);
			files.delete(card);
		}
		card.remove();
		syncGallery();
		status.textContent = 'Fotografie byla odebrána z galerie.';
		photoFocus = next?.querySelector('[data-photo-remove]') ?? input;
		confirmModal.hide();
	});
	pending.querySelector('[data-photo-undo]').addEventListener('click', () => {
		for (const key of removed) list.append(saved.get(key));
		removed.clear();
		syncGallery();
		status.textContent = 'Odebrané fotografie byly vráceny na konec galerie.';
		input.focus();
	});
	gallery.addEventListener('admin-reordered', syncGallery);

	try {
		const initial = JSON.parse(plan.value);
		for (const key of initial.removed) {
			if (!saved.has(key)) continue;
			saved.get(key).remove();
			removed.add(key);
		}
		for (const key of initial.order) {
			if (saved.has(key) && !removed.has(key)) list.append(saved.get(key));
		}
		if (initial.order.some((key) => typeof key === 'string' && key.startsWith('u'))) {
			status.textContent = 'Nové fotografie po chybě ve formuláři vyberte znovu.';
		}
	} catch (error) {
		if (!(error instanceof SyntaxError || error instanceof TypeError)) throw error;
	}

	gallery.dataset.photoReady = '';
	syncGallery();
})();
