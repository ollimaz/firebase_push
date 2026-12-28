<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Notification;

use OCA\FirebasePush\Service\PushQueue;
use OCP\Notification\IDeferrableApp;
use OCP\Notification\INotification;

/** Receives every notification next to the notifications app of Nextcloud. */
class PushApp implements IDeferrableApp {
	public function __construct(private PushQueue $queue) {
	}

	public function notify(INotification $notification): void {
		$this->queue->notify($notification);
	}

	/**
	 * The argument is only a filter and is also passed when nothing matches.
	 * DismissalObserver reports the notifications that were really removed.
	 */
	public function markProcessed(INotification $notification): void {
	}

	public function getCount(INotification $notification): int {
		return 0;
	}

	public function defer(): void {
		$this->queue->defer();
	}

	public function flush(): void {
		$this->queue->flush();
	}
}
