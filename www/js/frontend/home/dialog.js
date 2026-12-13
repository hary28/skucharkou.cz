function siteIcon(name) {
	return '<svg class="ui-icon" aria-hidden="true"><use href="' + document.body.dataset.sprite + '#' + name + '"></use></svg>';
}

const detail = byId('detail');

detail?.querySelector('.round').addEventListener('click', () => detail.close());

function showPanel(panel) {
	detail.querySelector('.guide-step')?.remove();
	detail.append(panel);
	if (!detail.open) detail.showModal();
	detail.scrollTop = 0;
}
