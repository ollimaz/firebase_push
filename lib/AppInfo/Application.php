<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\AppInfo;

use OCA\FirebasePush\Capabilities;
use OCA\FirebasePush\Listener\DeviceCleanupListener;
use OCA\FirebasePush\Notification\DismissalObserver;
use OCA\FirebasePush\Notification\PushApp;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Authentication\Events\TokenInvalidatedEvent;
use OCP\Notification\IManager;
use OCP\User\Events\UserDeletedEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'firebase_push';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerCapability(Capabilities::class);
		$context->registerNotifierService(DismissalObserver::class);
		$context->registerEventListener(UserDeletedEvent::class, DeviceCleanupListener::class);
		$context->registerEventListener(TokenInvalidatedEvent::class, DeviceCleanupListener::class);
	}

	public function boot(IBootContext $context): void {
		$context->injectFn(static function (IManager $manager): void {
			$manager->registerApp(PushApp::class);
		});
	}
}
