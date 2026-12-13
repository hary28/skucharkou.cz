const guideSteps = JSON.parse(detail?.dataset.steps || '[]');
let guideAnswers = [];
let guideRequest;

function quiz() {
	guideAnswers = [];
	showGuideStep(0);
}

function guideParameters() {
	return Object.fromEntries(guideSteps.map(({ key }, i) => [key, guideAnswers[i]?.id ?? 0]));
}

function chooseGuideOption(step, option) {
	if (guideAnswers[step]?.id !== option.id) guideAnswers.length = step;
	guideAnswers[step] = option;
	if (step + 1 < guideSteps.length) {
		showGuideStep(step + 1);
		return;
	}

	const url = new URL(detail.dataset.tipsUrl, location.href);
	for (const [key, id] of Object.entries(guideParameters())) {
		if (id) url.searchParams.set(key, id);
	}
	url.searchParams.set('seed', Math.floor(Math.random() * 2147483647));
	location.assign(url);
}

function guideButton(label, action, className = 'choice', back = false) {
	const button = document.createElement('button');
	button.type = 'button';
	button.className = className;
	button.textContent = label;
	if (back) button.insertAdjacentHTML('afterbegin', siteIcon('left') + ' ');
	button.addEventListener('click', action);
	return button;
}

async function showGuideStep(step) {
	guideRequest?.abort();
	const controller = new AbortController();
	guideRequest = controller;
	const question = guideSteps[step];
	const panel = byId('guide-template').content.firstElementChild.cloneNode(true);
	panel.querySelector('small').textContent = 'KROK ' + (step + 1) + ' / ' + guideSteps.length;
	const title = panel.querySelector('h2');
	title.textContent = question.title;
	showPanel(panel);
	title.focus();
	const options = panel.querySelector('.guide-options');
	const actions = panel.querySelector('.guide-actions');
	if (step) actions.append(guideButton('Zpět', () => showGuideStep(step - 1), 'choice', true));
	try {
		const data = await requestRecipes(detail.dataset.guideUrl, { step, ...guideParameters() }, controller.signal);
		if (controller.signal.aborted || !panel.isConnected) return;
		options.replaceChildren();
		for (const item of data.options) {
			const button = guideButton(item.name, () => chooseGuideOption(step, item));
			button.setAttribute('aria-pressed', String(guideAnswers[step]?.id === Number(item.id)));
			if (item.photo || item.icon != null) {
				const image = document.createElement('img');
				image.alt = '';
				image.src = item.photo ? publicBase + '/' + item.photo : detail.dataset.assets + '/icons/' + item.icon + '.webp?v=2';
				button.prepend(image);
			}
			const count = document.createElement('span');
			count.textContent = item.matches;
			count.title = 'Počet receptů';
			button.append(count);
			options.append(button);
		}
		if (!data.options.length) {
			options.textContent = [
				'Zatím tu nejsou žádné kategorie s recepty.',
				'Tyto recepty potřebují více než hodinu.',
				'Pro tento výběr nejsou v katalogu žádné přiřazené suroviny.',
			][step];
		}
		actions.append(guideButton(question.skip, () => chooseGuideOption(step, { id: 0 }), 'cta'));
	} catch {
		if (controller.signal.aborted) return;
		options.textContent = 'Možnosti se nepodařilo načíst.';
		actions.append(guideButton('Zkusit znovu', () => showGuideStep(step), 'cta'));
	}
}

document.querySelector('[data-edit-guide]')?.addEventListener('click', () => {
	const params = new URLSearchParams(location.search);
	guideAnswers = guideSteps.map(({ key }) => ({ id: Number(params.get(key)) }));
	showGuideStep(0);
});
detail?.addEventListener('close', () => guideRequest?.abort());
