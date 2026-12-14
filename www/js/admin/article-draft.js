(() => {
	const form = document.querySelector('.article-editor');
	if (!form) return;

	const fields = form.elements;
	const prefix = form.dataset.user + ':';
	const key = prefix + (form.querySelector('[data-article-path]').dataset.id || 'new');
	const note = form.querySelector('[data-autosave]');
	const notice = form.querySelector('[data-recovery]');
	const saved = form.querySelector('[data-saved-draft]')?.dataset;
	const names = ['title', 'slug', 'seo_title', 'meta_description', 'author_name', 'author_url', 'author_bio', 'share_alt', 'tags', 'publish_at', 'image_alt', 'perex_html', 'body_html'];
	const lists = ['recipe_ids', 'related_ids'];
	const checks = ['published', 'remove_photo', 'remove_share_photo'];
	const formatTime = (time) => new Date(time).toLocaleTimeString('cs-CZ');
	let db;
	let timer;
	let pending = false;
	let restoring = false;

	function failed() {
		note.textContent = 'Kopii se nepodařilo uložit. Uložte článek ručně.';
	}

	function snapshot() {
		const draft = { time: Date.now(), token: fields.draft_token.value, photo: fields.photo.files[0], share_photo: fields.share_photo.files[0] };
		for (const name of names) draft[name] = fields[name].value;
		for (const name of checks) draft[name] = !!fields[name]?.checked;
		for (const name of lists) draft[name] = fields[name].getSelection();
		return draft;
	}

	function restore(draft) {
		restoring = true;
		try {
			for (const name of names) {
				if (!(name in draft)) continue;
				const field = fields[name];
				const editor = field.richEditor;
				if (editor) editor.setContents(editor.clipboard.convert({ html: draft[name] }));
				else field.value = draft[name];
			}
			fields.slug.dispatchEvent(new Event('input'));
			for (const name of lists) fields[name].restoreSelection(draft[name]);
			for (const name of ['photo', 'share_photo']) {
				const transfer = new DataTransfer();
				if (draft[name]) transfer.items.add(draft[name]);
				fields[name].files = transfer.files;
				fields[name].dispatchEvent(new Event('change'));
			}
			for (const name of checks) {
				if (!fields[name]) continue;
				fields[name].checked = draft[name];
				fields[name].dispatchEvent(new Event('change'));
			}
			notice.hidden = true;
			note.textContent = 'Kopie obnovena. Zkontrolujte ji před uložením.';
		} finally {
			restoring = false;
		}
	}

	function save() {
		clearTimeout(timer);
		if (!pending || !db || !notice.hidden) return;
		try {
			const draft = snapshot();
			const tx = db.transaction('copies', 'readwrite');
			tx.objectStore('copies').put(draft, key);
			pending = false;
			tx.oncomplete = () => {
				if (!pending) note.textContent = 'Kopie v prohlížeči uložena v ' + formatTime(draft.time);
			};
			tx.onabort = failed;
		} catch {
			failed();
		}
	}

	function changed(event) {
		if (restoring || event.target.type === 'search') return;
		pending = true;
		clearTimeout(timer);
		if (!notice.hidden) {
			note.textContent = 'Vyberte, zda obnovit předchozí kopii.';
			return;
		}
		note.textContent = 'Ukládám místní kopii…';
		timer = setTimeout(save, 800);
	}

	form.addEventListener('input', changed);
	form.addEventListener('change', changed);
	form.addEventListener('submit', (event) => {
		if (event.defaultPrevented || !notice.hidden) return;
		pending = true;
		save();
	});
	document.addEventListener('visibilitychange', () => { if (document.hidden) save(); });
	window.addEventListener('pagehide', save);
	try {
		const request = indexedDB.open('skucharkou-article-drafts', 1);
		request.onupgradeneeded = () => request.result.createObjectStore('copies');
		request.onerror = failed;
		request.onsuccess = () => {
			db = request.result;
			const store = db.transaction('copies', 'readwrite').objectStore('copies');
			// A repeated flash on reload must never erase a newer draft.
			if (saved?.savedDraft && prefix + saved.savedDraft !== key) {
				const previousKey = prefix + saved.savedDraft;
				const previous = store.get(previousKey);
				previous.onsuccess = () => {
					if (previous.result?.token === saved.savedToken) store.delete(previousKey);
				};
			}
			const read = store.get(key);
			read.onerror = failed;
			read.onsuccess = () => {
				const draft = read.result;
				if (draft && draft.token === saved?.savedToken) {
					store.delete(key);
					return;
				}
				if (!draft) {
					if (pending) save();
					return;
				}
				notice.hidden = false;
				notice.querySelector('span').textContent = 'Rozepsaná kopie z ' + new Date(draft.time).toLocaleString('cs-CZ') + ' · ' + (draft.title || 'Bez nadpisu');
				notice.querySelector('[data-restore]').addEventListener('click', () => restore(draft));
				notice.querySelector('[data-discard]').addEventListener('click', () => {
					db.transaction('copies', 'readwrite').objectStore('copies').delete(key);
					notice.hidden = true;
					note.textContent = 'Předchozí kopie byla odstraněna.';
					if (pending) save();
				});
			};
		};
	} catch {
		failed();
	}
})();
