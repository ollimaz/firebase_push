<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Notification;

use OCA\FirebasePush\AppInfo\Application;
use OCA\FirebasePush\Service\PushQueue;
use OCP\Notification\IDismissableNotifier;
use OCP\Notification\INotification;
use OCP\Notification\UnknownNotificationException;

/**
 * Nextcloud announces every removed notification to all dismissable notifiers.
 * This one only listens and leaves the handling to the app in charge.
 */
class DismissalObserver implements IDismissableNotifier {
	public function __construct(private PushQueue $queue) {
	}

	public function getID(): string {
		return Application::APP_ID;
	}

	public function getName(): string {
		return 'Firebase Push Bridge';
	}

	public function prepare(INotification $notification, string $languageCode): INotification {
		throw new UnknownNotificationException();
	}

	public function dismissNotification(INotification $notification): void {
		$this->queue->dismiss($notification);
		throw new UnknownNotificationException();
	}
}
