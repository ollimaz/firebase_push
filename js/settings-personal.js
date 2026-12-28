/* SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

(() => {
const list = document.getElementById('fbpush-devices');
if (!list) return;
const t = (s, v) => window.t('firebase_push', s, v, undefined, { escape: false, sanitize: false });
const message = document.getElementById('fbpush-message');

const show = (text, failed = false) => {
	message.textContent = text;
	message.classList.toggle('fbpush-error', failed);
};
const request = async (method, path = '') => {
	const response = await fetch(OC.getRootPath() + '/ocs/v2.php/apps/firebase_push/api/v1/devices' + path + '?format=json', {
		method,
		headers: { requesttoken: OC.requestToken, 'OCS-APIRequest': 'true' },
	});
	if (response.status === 429) throw new Error(t('Please wait a moment and try again'));
	if (response.status === 410) throw new Error(t('Firebase no longer knows this device. It was removed.'));
	if (response.status === 412) throw new Error(t('Firebase is not configured'));
	if (!response.ok) throw new Error(t('Something went wrong'));
	return (await response.json()).ocs.data;
};
const button = (label, action) => {
	const el = Object.assign(document.createElement('button'), { type: 'button', textContent: label });
	el.addEventListener('click', async () => {
		el.disabled = true;
		try {
			await action();
		} catch (e) {
			show(e.message, true);
		}
		el.disabled = false;
		await load();
	});
	return el;
};
const row = (device) => {
	const li = document.createElement('li');
	const info = document.createElement('div');
	info.className = 'fbpush-device';
	const platform = device.platform === 'ios' ? 'iOS' : 'Android';
	const date = new Date(device.updatedAt * 1000).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' });
	const details = document.createElement('span');
	details.textContent = t('{platform}, last registered {date}', { platform, date });
	info.append(device.name || t('Unnamed device'), details);
	const path = '/' + encodeURIComponent(device.installationId);
	li.append(info,
		button(t('Send test'), async () => { await request('POST', path + '/test'); show(t('Test notification sent')); }),
		button(t('Remove'), async () => { await request('DELETE', path); show(t('Device removed')); }));
	return li;
};
const load = async () => {
	try {
		const devices = await request('GET');
		list.replaceChildren(...devices.map(row));
		document.getElementById('fbpush-empty').hidden = devices.length > 0;
	} catch (e) {
		show(e.message, true);
	}
};
load();
})();
