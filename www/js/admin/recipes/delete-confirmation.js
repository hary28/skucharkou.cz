const recipeDelete = document.querySelector('[data-recipe-delete]');
const recipeDeleteConfirm = document.querySelector('[data-recipe-delete-confirm]');
if (bootstrapUI && recipeDelete && recipeDeleteConfirm) {
	const modal = bootstrapUI.Modal.getOrCreateInstance(recipeDeleteConfirm);
	const cancel = recipeDeleteConfirm.querySelector('[data-bs-dismiss="modal"]');
	recipeDelete.addEventListener('click', (event) => {
		if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
		event.preventDefault();
		modal.show(recipeDelete);
	});
	recipeDeleteConfirm.addEventListener('shown.bs.modal', () => cancel.focus());
	recipeDeleteConfirm.addEventListener('hidden.bs.modal', () => recipeDelete.focus());
}
