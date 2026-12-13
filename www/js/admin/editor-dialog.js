function initializeAdminEditor(dialog) {
	const modal = bootstrapUI.Modal.getOrCreateInstance(dialog);
	const body = dialog.querySelector('.modal-body');
	const content = dialog.querySelector('[data-admin-editor-form]');
	const footer = dialog.querySelector('[data-admin-editor-footer]');
	const dismiss = footer.querySelector('[data-bs-dismiss="modal"]');
	const title = dialog.querySelector('h2');
	const status = dialog.querySelector('[data-admin-editor-status]');
	const fallback = dialog.querySelector('[data-admin-editor-fallback]');
	const closeButton = dialog.querySelector('[data-admin-editor-close]');
	const confirmation = dialog.querySelector('[data-admin-editor-confirm]');
	const keepButton = dialog.querySelector('[data-admin-editor-keep]');
	let opener;
	let request;
	let changed = false;
	let saving = false;
	let listStatusTimer;

	function clearFooter() {
		footer.querySelector('[type="submit"]')?.remove();
		footer.hidden = true;
	}

	function showStatus(message, error = false) {
		status.setAttribute('role', error ? 'alert' : 'status');
		status.textContent = message;
		status.hidden = !message;
		status.classList.toggle('alert', error);
		status.classList.toggle('alert-danger', error);
	}

	function removeDeletedRow({ removedRow, message }) {
		const row = opener?.closest('[data-admin-list-row]');
		if (!row || row.dataset.adminListRow !== removedRow) return false;

		const list = row.parentElement;
		const panel = list.closest('[data-admin-list]');
		if (panel.querySelector('.search-pagination')) {
			location.reload();
			return true;
		}
		const notice = panel.querySelector('[data-admin-list-status]');
		opener =
			(row.nextElementSibling ?? row.previousElementSibling)?.querySelector('a') ??
			document.querySelector('.admin-page-heading .btn');
		request = null;
		changed = false;
		saving = false;
		closeButton.disabled = false;
		modal.hide();

		function remove() {
			row.remove();
			if (!list.children.length) {
				list.hidden = true;
				panel.querySelector('[data-admin-list-empty]').hidden = false;
			}
		}

		row.inert = true;
		if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
			remove();
		} else {
			row
				.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 200, fill: 'forwards' })
				.finished.then(remove, remove);
		}
		notice.hidden = false;
		notice.textContent = message;
		clearTimeout(listStatusTimer);
		listStatusTimer = setTimeout(() => {
			notice.hidden = true;
		}, 10_000);
		return true;
	}

	async function renderForm(url, options = {}, previousForm = null) {
		const controller = new AbortController();
		request = controller;
		const valid = () => request === controller && !controller.signal.aborted;
		try {
			const response = await fetch(url, {
				...options,
				mode: 'same-origin',
				signal: controller.signal,
				headers: { 'X-Requested-With': 'XMLHttpRequest' },
			});
			if (!response.ok) throw new Error('Editor request failed');
			const destination = new URL(response.url);
			if (response.headers.get('Content-Type')?.includes('application/json')) {
				const payload = await response.json();
				if (!valid()) return;
				if (previousForm && typeof payload.message === 'string' && removeDeletedRow(payload)) return;
				if (typeof payload.redirect !== 'string') throw new Error('Missing redirect');
				const redirect = new URL(payload.redirect, destination);
				if (redirect.origin !== location.origin) throw new Error('Invalid redirect origin');
				location.assign(redirect.href);
				request = null;
				return;
			}

			const page = new DOMParser().parseFromString(await response.text(), 'text/html');
			const fragment = page.querySelector('[data-admin-modal-content]');
			const section = fragment?.querySelector('[data-admin-modal-form]');
			const form = section?.querySelector('form');
			const heading = fragment?.querySelector('h1');
			if (!section || !heading || response.redirected) throw new Error('Missing editor content');
			if (!valid()) return;

			if (form) {
				form.action = new URL(form.getAttribute('action') || destination.href, destination).href;
				if (previousForm) {
					for (const fileInput of form.querySelectorAll('input[type="file"]')) {
						const previous = previousForm.elements.namedItem(fileInput.name);
						if (previous?.files?.length) fileInput.files = previous.files;
					}
				}
			}
			title.textContent = heading.textContent.trim();
			clearFooter();
			const submit = form?.querySelector('[type="submit"]');
			if (submit) {
				form.id ||= 'admin-editor-form';
				submit.setAttribute('form', form.id);
				const row = submit.closest('.admin-form-field');
				footer.append(submit);
				row?.remove();
			}
			dismiss.textContent = submit ? 'Zrušit' : 'Zavřít';
			footer.hidden = false;
			content.replaceChildren(...section.childNodes);
			showStatus('');
			body.scrollTop = 0;
			modal.handleUpdate();
			const invalid = form?.querySelector('[aria-invalid="true"], input.error, select.error, textarea.error');
			if (previousForm) (invalid ?? body).focus({ preventScroll: true });
			else if (submit?.classList.contains('btn-danger')) dismiss.focus();
		} catch {
			if (!valid()) return;
			showStatus(
				previousForm ? 'Výsledek uložení se nepodařilo ověřit.' : 'Formulář se nepodařilo načíst.',
				true,
			);
			fallback.hidden = Boolean(previousForm);
		} finally {
			if (valid()) {
				request = null;
				saving = false;
				closeButton.disabled = false;
				const submit = footer.querySelector('[type="submit"]');
				if (submit) submit.disabled = false;
				if (previousForm) previousForm.inert = false;
			}
		}
	}

	document.addEventListener('click', (event) => {
		const link = event.target.closest('a[data-admin-modal]');
		if (
			!link ||
			dialog.classList.contains('show') ||
			event.defaultPrevented ||
			event.button !== 0 ||
			event.ctrlKey ||
			event.metaKey ||
			event.altKey ||
			event.shiftKey
		)
			return;
		const url = new URL(link.href);
		if (url.origin !== location.origin) return;

		event.preventDefault();
		const fromSearch = searchDialog?.contains(link);
		opener = fromSearch ? document.querySelector('[data-admin-search-open]') : link;
		if (accountToggle?.parentElement.contains(link)) {
			opener = accountToggle;
			bootstrapUI.Dropdown.getOrCreateInstance(accountToggle).hide();
		}
		fallback.href = url.href;
		fallback.hidden = true;
		title.textContent = 'Editační formulář';
		changed = false;
		confirmation.hidden = true;
		showStatus('Načítám formulář…');
		const showEditor = () => {
			modal.show(opener);
			void renderForm(url);
		};
		if (fromSearch) {
			searchDialog.addEventListener('hidden.bs.modal', showEditor, { once: true });
			bootstrapUI.Modal.getInstance(searchDialog).hide();
		} else {
			showEditor();
		}
	});

	for (const eventName of ['input', 'change']) {
		content.addEventListener(eventName, () => {
			changed = true;
		});
	}
	content.addEventListener('submit', (event) => {
		event.preventDefault();
		if (saving) return;
		const form = event.target;
		const data = event.submitter ? new FormData(form, event.submitter) : new FormData(form);
		const options = {
			method: 'POST',
			body: form.enctype === 'multipart/form-data' ? data : new URLSearchParams(data),
		};
		confirmation.hidden = true;
		changed = true;
		saving = true;
		closeButton.disabled = true;
		if (event.submitter) event.submitter.disabled = true;
		form.inert = true;
		showStatus('Ukládám…');
		void renderForm(form.action, options, form);
	});

	keepButton.addEventListener('click', () => {
		confirmation.hidden = true;
		dialog.focus();
	});
	dialog.querySelector('[data-admin-editor-discard]').addEventListener('click', () => {
		changed = false;
		modal.hide();
	});
	dialog.addEventListener('hide.bs.modal', (event) => {
		if (saving) {
			event.preventDefault();
			return;
		}
		if (!changed) return;
		event.preventDefault();
		confirmation.hidden = false;
		keepButton.focus();
	});
	dialog.addEventListener('hidden.bs.modal', () => {
		request?.abort();
		request = null;
		content.replaceChildren();
		clearFooter();
		opener?.focus({ preventScroll: true });
	});
}
