/* SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

(() => {
const root = document.getElementById('fbpush-admin');
if (!root) return;
const t = (s, v) => window.t('firebase_push', s, v, undefined, { escape: false, sanitize: false });
const $ = (id) => document.getElementById('fbpush-' + id);
let state = window.OCP.InitialState.loadState('firebase_push', 'admin');

const show = (el, text, failed = false) => {
	el.textContent = text;
	el.classList.toggle('fbpush-error', failed);
};
const request = async (method, path, body) => {
	const response = await fetch(OC.getRootPath() + '/ocs/v2.php/apps/firebase_push/admin/' + path + '?format=json', {
		method,
		headers: { requesttoken: OC.requestToken, 'OCS-APIRequest': 'true', 'Content-Type': 'application/json' },
		body: body && JSON.stringify(body),
	});
	const data = (await response.json()).ocs;
	if (!response.ok) throw new Error(data.data?.error || data.meta?.message || t('Something went wrong'));
	return data.data;
};
const confirmPassword = () => new Promise((resolve, reject) => {
	OC.PasswordConfirmation.requirePasswordConfirmation(resolve, {}, () => reject(new Error(t('Not saved'))));
});

const render = () => {
	$('account').hidden = !state.configured;
	$('missing').hidden = state.configured;
	$('test').hidden = $('remove').hidden = !state.configured;
	$('project').textContent = state.projectId;
	$('email').textContent = state.clientEmail;
	$('talk').checked = state.talkOnly;
	$('text').checked = state.includeText;
};
const test = async () => {
	show($('message'), t('Testing …'));
	await request('POST', 'test');
	show($('message'), t('The connection to Firebase works'));
};
const run = (target, action) => async () => {
	try {
		await action();
	} catch (e) {
		show(target, e.message, true);
	}
	render();
};

$('choose').addEventListener('click', () => $('file').click());
$('file').addEventListener('change', run($('message'), async () => {
	const file = $('file').files[0];
	if (!file) return;
	const serviceAccount = await file.text();
	$('file').value = '';
	await confirmPassword();
	state = await request('PUT', 'credentials', { serviceAccount });
	render();
	await test();
}));
$('test').addEventListener('click', run($('message'), test));
$('remove').addEventListener('click', run($('message'), async () => {
	await confirmPassword();
	state = await request('DELETE', 'credentials');
	show($('message'), t('Disconnected'));
}));
for (const id of ['talk', 'text']) {
	$(id).addEventListener('change', run($('options-message'), async () => {
		const options = { talkOnly: $('talk').checked, includeText: $('text').checked };
		await confirmPassword();
		state = await request('PUT', 'options', options);
		show($('options-message'), t('Saved'));
	}));
}
render();
})();
