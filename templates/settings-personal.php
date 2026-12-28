<?php
declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

\OCP\Util::addStyle('firebase_push', 'settings');
\OCP\Util::addScript('firebase_push', 'settings-personal');
?>
<div class="section fbpush" id="fbpush-personal">
	<h2><?php p($l->t('Devices with push notifications')); ?></h2>
	<p class="fbpush-muted"><?php p($l->t('These devices get your notifications through the mobile app of this Nextcloud. A device appears here after you log in to the app. The official Nextcloud apps are not listed.')); ?></p>
	<p id="fbpush-empty" hidden><?php p($l->t('No devices yet')); ?></p>
	<ul id="fbpush-devices"></ul>
	<p id="fbpush-message" role="status"></p>
</div>
