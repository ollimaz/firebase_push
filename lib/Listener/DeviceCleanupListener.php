<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Listener;

use OCA\FirebasePush\Db\DeviceMapper;
use OCP\Authentication\Events\TokenInvalidatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;

/**
 * Stops pushes as soon as a user is deleted or the app password or session
 * that registered the device is revoked.
 *
 * @template-implements IEventListener<UserDeletedEvent|TokenInvalidatedEvent>
 */
class DeviceCleanupListener implements IEventListener {
	public function __construct(private DeviceMapper $mapper) {
	}

	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$this->mapper->deleteForUser($event->getUser()->getUID());
		} elseif ($event instanceof TokenInvalidatedEvent) {
			$this->mapper->deleteForAuthToken($event->getToken()->getId());
		}
	}
}
