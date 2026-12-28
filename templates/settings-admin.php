<?php
declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

\OCP\Util::addStyle('firebase_push', 'settings');
\OCP\Util::addScript('firebase_push', 'settings-admin');
?>
<div class="section fbpush" id="fbpush-admin">
	<h2><?php p($l->t('Firebase project')); ?></h2>
	<p class="fbpush-muted"><?php p($l->t('Create a service account key in the Firebase console under "Project settings", "Service accounts", and choose the downloaded file here. The private key is stored encrypted and never shown again.')); ?></p>
	<dl id="fbpush-account" hidden>
		<dt><?php p($l->t('Project')); ?></dt><dd id="fbpush-project"></dd>
		<dt><?php p($l->t('Service account')); ?></dt><dd id="fbpush-email"></dd>
	</dl>
	<p id="fbpush-missing" hidden><?php p($l->t('No project is connected yet. Nothing is sent to Firebase.')); ?></p>
	<input type="file" id="fbpush-file" accept="application/json,.json" hidden>
	<div class="fbpush-row">
		<button type="button" class="primary" id="fbpush-choose"><?php p($l->t('Choose key file')); ?></button>
		<button type="button" id="fbpush-test"><?php p($l->t('Test connection')); ?></button>
		<button type="button" id="fbpush-remove"><?php p($l->t('Disconnect')); ?></button>
	</div>
	<p id="fbpush-message" role="status"></p>

	<h2><?php p($l->t('What is sent')); ?></h2>
	<p>
		<input type="checkbox" class="checkbox" id="fbpush-talk">
		<label for="fbpush-talk"><?php p($l->t('Only forward notifications from Talk')); ?></label>
	</p>
	<p>
		<input type="checkbox" class="checkbox" id="fbpush-text">
		<label for="fbpush-text"><?php p($l->t('Include the notification text')); ?></label>
	</p>
	<p class="fbpush-muted"><?php p($l->t('Names and message previews then pass through the servers of Google and, for iOS, of Apple. Without this option the mobile app only gets references and loads the content from this Nextcloud.')); ?></p>
	<p id="fbpush-options-message" role="status"></p>
</div>
