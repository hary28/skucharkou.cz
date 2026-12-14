(() => {
	const form = document.querySelector('.article-editor');
	if (!form) return;

	const path = form.querySelector('[data-article-path]');
	const slug = form.elements.slug;
	function showPath() {
		path.textContent = slug.value
			? '/clanek/' + slug.value
			: 'Prázdná adresa se vytvoří z nadpisu.';
	}
	slug.addEventListener('input', showPath);
	showPath();

	const image = form.querySelector('[data-article-image]');
	const original = image.src;
	const photo = form.elements.photo;
	const remove = form.elements.remove_photo;
	let preview;
	photo.addEventListener('change', () => {
		if (preview) URL.revokeObjectURL(preview);
		preview = photo.files.length ? URL.createObjectURL(photo.files[0]) : null;
		image.src = preview || original;
		image.classList.remove('article-image-removed');
		if (remove) remove.checked = false;
	});
	remove?.addEventListener('change', () => {
		if (remove.checked) photo.value = '';
		image.src = original;
		image.classList.toggle('article-image-removed', remove.checked);
	});

	const fields = form.elements;
	const social = form.querySelector('[data-share-preview]');
	let shareUrl;
	function updateSeo() {
		const headline = fields.title.value.trim();
		const title = fields.seo_title.value.trim() || (headline || 'Nadpis článku') + ' | S kuchařkou';
		const plain = field => field.richEditor?.getText().trim().replace(/\s+/g, ' ');
		const auto = plain(fields.perex_html) || plain(fields.body_html) || headline;
		const description = fields.meta_description.value.trim() || (auto.length > 160 ? auto.slice(0, 159) + '…' : auto);
		for (const node of form.querySelectorAll('[data-preview-title]')) node.textContent = title;
		for (const node of form.querySelectorAll('[data-preview-description]')) node.textContent = description;
		for (const node of form.querySelectorAll('[data-count]')) {
			const field = fields[node.dataset.count];
			node.textContent = Array.from(field.value).length + ' / ' + field.maxLength + ' znaků';
		}
		const autoSlug = headline.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
		form.querySelector('[data-search-url]').textContent = 'www.skucharkou.cz/clanek/' + (slug.value || autoSlug || 'clanek');
		const own = fields.remove_share_photo?.checked ? '' : shareUrl || social.dataset.original;
		const main = remove?.checked || image.src.endsWith('/photo-placeholder.svg') ? '' : image.src;
		const recipe = form.querySelector('#article-recipes [data-sort-item]')?.articleItem?.image;
		const source = own || main || (recipe && '/' + recipe) || fields.body_html.richEditor?.root.querySelector('img')?.src || social.dataset.default;
		if (social.getAttribute('src') !== source) social.src = source;
		social.alt = (own ? fields.share_alt.value : fields.image_alt.value) || headline;
	}
	fields.share_photo.addEventListener('change', () => {
		if (shareUrl) URL.revokeObjectURL(shareUrl);
		shareUrl = fields.share_photo.files.length ? URL.createObjectURL(fields.share_photo.files[0]) : null;
		if (fields.remove_share_photo) fields.remove_share_photo.checked = false;
		updateSeo();
	});
	fields.remove_share_photo?.addEventListener('change', () => {
		if (fields.remove_share_photo.checked) {
			fields.share_photo.value = '';
			if (shareUrl) URL.revokeObjectURL(shareUrl);
			shareUrl = null;
		}
		updateSeo();
	});
	form.addEventListener('input', updateSeo);
	form.addEventListener('change', updateSeo);
	updateSeo();

	selection(form.querySelector('#article-recipes'), form.elements.recipe_ids, 50, 'Zatím není vybraný žádný recept.');
	selection(form.querySelector('#article-related'), form.elements.related_ids, 12, 'Automatický výběr podle štítků');
	updateSeo();

	function selection(panel, field, max, empty) {
		const list = panel.querySelector('[data-sort-list]');
		const template = panel.querySelector('template');
		const input = panel.querySelector('[data-article-search]');
		const matches = panel.querySelector('[data-article-matches]');
		const status = panel.querySelector('[data-article-status]');
		const ids = () => Array.from(list.querySelectorAll('[data-sort-item]'), (row) => Number(row.dataset.id));
		function sync() {
			const value = JSON.stringify(ids());
			if (field.value !== value) {
				field.value = value;
				field.dispatchEvent(new Event('input', { bubbles: true }));
			}
			status.textContent = list.children.length ? '' : empty;
		}
		function label(item) {
			return item.title + (item.detail === 'Publikováno' ? '' : ' (' + item.detail.toLowerCase() + ')');
		}
		function add(item) {
			const row = template.content.firstElementChild.cloneNode(true);
			row.dataset.id = item.id;
			row.articleItem = item;
			row.querySelector('[data-title]').textContent = label(item);
			row.querySelector('[data-remove]').setAttribute('aria-label', 'Odebrat ' + item.title);
			list.append(row);
		}
		field.getSelection = () => Array.from(list.querySelectorAll('[data-sort-item]'), (row) => row.articleItem);
		field.restoreSelection = (items) => {
			list.replaceChildren();
			for (const item of items) add(item);
			sync();
		};
		field.restoreSelection(JSON.parse(field.dataset.selected));
		panel.addEventListener('admin-reordered', sync);
		list.addEventListener('click', (event) => {
			const button = event.target.closest('[data-remove]');
			if (!button) return;
			button.closest('li').remove();
			sync();
			input.focus();
		});

		let timer;
		let pending;
		let selected = -1;
		function close() {
			clearTimeout(timer);
			pending?.abort();
			pending = null;
			selected = -1;
			matches.hidden = true;
			matches.replaceChildren();
			input.setAttribute('aria-expanded', 'false');
			input.removeAttribute('aria-activedescendant');
			status.textContent = list.children.length ? '' : empty;
		}
		function select(index, scroll = false) {
			const options = matches.children;
			if (!options.length) return;
			options[selected]?.setAttribute('aria-selected', 'false');
			selected = (index + options.length) % options.length;
			const option = options[selected];
			option.setAttribute('aria-selected', 'true');
			input.setAttribute('aria-activedescendant', option.id);
			if (scroll) option.scrollIntoView({ block: 'nearest' });
		}
		function position() {
			if (matches.hidden) return;
			const rect = input.getBoundingClientRect();
			const viewport = window.visualViewport;
			const top = viewport?.offsetTop || 0;
			const bottom = top + (viewport?.height || window.innerHeight);
			const above = rect.top - Math.max(top, document.querySelector('.recipe-editor-nav').getBoundingClientRect().bottom);
			const below = Math.min(bottom, form.querySelector('.recipe-editor-actions').getBoundingClientRect().top) - rect.bottom;
			const upwards = below < Math.min(240, matches.scrollHeight + 10) && above > below;
			matches.classList.toggle('above', upwards);
			matches.style.setProperty('--available', Math.max(50, (upwards ? above : below) - 10) + 'px');
		}
		function render(items) {
			const chosen = ids();
			const available = items.filter(item => !chosen.includes(Number(item.id))).slice(0, 15);
			if (!available.length) {
				status.textContent = items.length ? 'Všechny nalezené položky už jsou vybrané.' : 'Žádné výsledky.';
				return;
			}
			available.forEach((item, index) => {
				const button = document.createElement('button');
				button.type = 'button';
				button.className = 'btn btn-outline-secondary btn-add';
				button.id = panel.id + '-option-' + index;
				button.tabIndex = -1;
				button.setAttribute('role', 'option');
				button.setAttribute('aria-selected', 'false');
				button.textContent = label(item);
				button.addEventListener('pointerenter', () => select(index));
				button.addEventListener('mousedown', event => event.preventDefault());
				button.addEventListener('click', () => {
					add(item);
					input.value = '';
					input.focus({ preventScroll: true });
					close();
					sync();
				});
				matches.append(button);
			});
			status.textContent = '';
			matches.hidden = false;
			matches.scrollTop = 0;
			input.setAttribute('aria-expanded', 'true');
			position();
			select(0);
		}
		function search() {
			close();
			if (list.children.length >= max) {
				status.textContent = 'Vybrat můžete nejvýše ' + max + ' položek.';
				return;
			}
			const q = input.value.trim();
			const controller = pending = new AbortController();
			status.textContent = 'Hledám…';
			timer = setTimeout(async () => {
				try {
					const url = new URL(input.dataset.articleSearch, location.href);
					url.searchParams.set('q', q);
					const response = await fetch(url, {
						signal: controller.signal,
						cache: 'no-store',
						headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
					});
					if (!response.ok || response.redirected) throw new Error();
					const items = await response.json();
					if (!controller.signal.aborted) render(items);
				} catch {
					if (!controller.signal.aborted) status.textContent = 'Hledání se nezdařilo. Kliknutím do pole to zkuste znovu.';
				} finally {
					if (pending === controller) pending = null;
				}
			}, q ? 180 : 0);
		}
		input.addEventListener('focus', search);
		input.addEventListener('click', () => {
			if (!pending && matches.hidden) search();
		});
		input.addEventListener('input', search);
		input.addEventListener('blur', close);
		input.addEventListener('keydown', (event) => {
			if (event.isComposing) return;
			if (event.key === 'Enter') {
				event.preventDefault();
				matches.children[selected]?.click();
			} else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
				event.preventDefault();
				if (!matches.hidden) select(selected + (event.key === 'ArrowDown' ? 1 : -1), true);
				else if (!pending) search();
			} else if (event.key === 'Escape') {
				event.preventDefault();
				input.value = '';
				close();
			}
		});
		window.addEventListener('resize', position);
		window.visualViewport?.addEventListener('resize', position);
	}

	const editor = form.elements.body_html.richEditor;
	if (!editor) return;
	const dialog = document.querySelector('[data-image-dialog]');
	const file = dialog.querySelector('[type=file]');
	const alt = dialog.querySelector('[type=text]');
	const message = dialog.querySelector('[role=status]');
	const feedback = form.querySelector('[data-inline-status]');
	let position;
	editor.getModule('toolbar').addHandler('image', () => {
		position = editor.getSelection(true).index;
		dialog.querySelector('form').reset();
		message.textContent = 'JPG, PNG nebo WebP do 5 MB.';
		dialog.showModal();
	});
	dialog.querySelector('[data-cancel]').addEventListener('click', () => dialog.close());
	dialog.querySelector('form').addEventListener('submit', async (event) => {
		event.preventDefault();
		const item = file.files[0];
		if (!item || !['image/jpeg', 'image/png', 'image/webp'].includes(item.type) || item.size > 5 * 1024 * 1024) {
			message.textContent = 'Vyberte JPG, PNG nebo WebP do 5 MB.';
			return;
		}
		const submit = dialog.querySelector('[type=submit]');
		submit.disabled = true;
		try {
			const bitmap = await createImageBitmap(item);
			const canvas = document.createElement('canvas');
			const scale = Math.min(1, 1500 / Math.max(bitmap.width, bitmap.height));
			canvas.width = Math.max(1, Math.round(bitmap.width * scale));
			canvas.height = Math.max(1, Math.round(bitmap.height * scale));
			canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
			bitmap.close();
			const url = canvas.toDataURL('image/webp', 0.85);
			if (!dialog.open) return;
			if (form.elements.body_html.value.length + url.length > 5300000) {
				message.textContent = 'Nejdřív článek uložte, pak můžete přidat další obrázky.';
				return;
			}
			dialog.close();
			editor.insertEmbed(position, 'image', url, 'user');
			if (alt.value.trim()) editor.formatText(position, 1, 'alt', alt.value.trim(), 'user');
			editor.setSelection(position + 1, 0);
			feedback.textContent = 'Obrázek se nahraje při uložení článku.';
		} catch {
			message.textContent = 'Obrázek se nepodařilo načíst. Vyberte prosím jiný.';
		} finally {
			submit.disabled = false;
		}
	});
	form.addEventListener('submit', (event) => {
		const bytes = new Blob([form.elements.body_html.value]).size;
		const limit = Number(form.dataset.postLimit);
		if (bytes > 5500000 || (limit && bytes + (photo.files[0]?.size || 0) + (form.elements.share_photo.files[0]?.size || 0) + 64000 > limit)) {
			event.preventDefault();
			feedback.textContent = 'Obrázky jsou příliš velké. Zmenšete je nebo část odeberte před uložením.';
			feedback.scrollIntoView({ block: 'center' });
		}
	});
})();
