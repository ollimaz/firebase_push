<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Service;

use OCA\FirebasePush\Db\Device;
use OCA\FirebasePush\Db\DeviceMapper;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\AlreadyProcessedException;
use OCP\Notification\IManager;
use OCP\Notification\IncompleteParsedNotificationException;
use OCP\Notification\INotification;
use OCP\Security\ICrypto;
use OCP\UserStatus\IManager as IUserStatusManager;
use OCP\UserStatus\IUserStatus;
use Psr\Log\LoggerInterface;

/**
 * Collects the notifications of the current request and forwards them in one go.
 *
 * Collecting only touches the memory. Talk sends call notifications inside a database
 * transaction, so queries and requests to Firebase have to wait until it is over.
 */
class PushQueue {
	/** @var INotification[] */
	private array $notifications = [];
	/** @var array<string, INotification> latest dismissed notification for each object */
	private array $dismissals = [];
	private bool $deferred = false;
	private bool $sending = false;
	private bool $sendsOnShutdown = false;

	public function __construct(
		private ConfigService $config,
		private DeviceMapper $mapper,
		private MessageBuilder $builder,
		private FirebaseClient $firebase,
		private IManager $notificationManager,
		private IUserManager $userManager,
		private IUserStatusManager $userStatusManager,
		private IFactory $l10nFactory,
		private ICrypto $crypto,
		private IDBConnection $db,
		private LoggerInterface $logger,
	) {
	}

	public function notify(INotification $notification): void {
		if (!$this->isForwarded($notification)) {
			return;
		}
		// Ringing again first removes the old call. The two messages could overtake
		// each other, and the late removal would then stop the new call.
		unset($this->dismissals[$this->key($notification)]);
		$this->notifications[] = clone $notification;
		$this->sendWhenPossible();
	}

	public function dismiss(INotification $notification): void {
		if (!$this->isForwarded($notification)) {
			return;
		}
		$key = $this->key($notification);
		$known = $this->dismissals[$key] ?? null;
		if ($known === null || $known->getDateTime() < $notification->getDateTime()) {
			$this->dismissals[$key] = clone $notification;
		}
		$this->sendWhenPossible();
	}

	public function defer(): void {
		$this->deferred = true;
	}

	public function flush(): void {
		$this->deferred = false;
		$this->sendWhenPossible();
	}

	private function isForwarded(INotification $notification): bool {
		return $this->config->isReady()
			&& ($notification->getApp() === MessageBuilder::TALK || !$this->config->isTalkOnly());
	}

	private function key(INotification $notification): string {
		return implode("\0", [$notification->getUser(), $notification->getApp(), $notification->getObjectType(), $notification->getObjectId()]);
	}

	private function sendWhenPossible(): void {
		if ($this->deferred || $this->sending || ($this->notifications === [] && $this->dismissals === [])) {
			return;
		}
		if (!$this->db->inTransaction()) {
			$this->send();
		} elseif (!$this->sendsOnShutdown) {
			$this->sendsOnShutdown = true;
			register_shutdown_function(function (): void {
				$this->sendsOnShutdown = false;
				$this->send();
			});
		}
	}

	private function send(): void {
		$this->sending = true;
		try {
			// Preparing a notification can dismiss others, they follow in the second round.
			for ($round = 0; $round < 2 && ($this->notifications !== [] || $this->dismissals !== []); $round++) {
				$notifications = $this->notifications;
				$dismissals = $this->dismissals;
				$this->notifications = $this->dismissals = [];
				$this->forward($notifications, $dismissals);
			}
		} catch (\Throwable $e) {
			$this->logger->error('Forwarding notifications to Firebase failed', ['exception' => $e]);
		} finally {
			$this->notifications = $this->dismissals = [];
			$this->sending = false;
		}
	}

	/**
	 * @param INotification[] $notifications
	 * @param array<string, INotification> $dismissals
	 */
	private function forward(array $notifications, array $dismissals): void {
		$userIds = array_map(static fn (INotification $n): string => $n->getUser(), [...$notifications, ...array_values($dismissals)]);
		$devices = $this->mapper->findByUsers(array_values(array_unique($userIds)));
		if ($devices === []) {
			return;
		}
		$statuses = $this->userStatusManager->getUserStatuses(array_map(strval(...), array_keys($devices)));

		$targets = $messages = [];
		$add = function (Device $device, array $message) use (&$targets, &$messages): void {
			$targets[] = $device;
			$messages[] = $this->address($device, $message);
		};
		foreach ($notifications as $notification) {
			$userId = $notification->getUser();
			if (!isset($devices[$userId])) {
				continue;
			}
			$user = $this->userManager->get($userId);
			if ($user === null || !$user->isEnabled()) {
				continue;
			}
			$language = $this->l10nFactory->getUserLanguage($user);
			$prepared = $this->prepare($notification, $language);
			if ($prepared === null) {
				continue;
			}
			// Apps such as the two-factor notification only set the priority while preparing.
			$status = $statuses[$userId] ?? null;
			if ($status instanceof IUserStatus && $status->getStatus() === IUserStatus::DND && !$prepared->isPriorityNotification()) {
				continue;
			}
			$text = $this->config->includesText() ? $prepared->getParsedSubject() : null;
			foreach ($devices[$userId] as $device) {
				$add($device, $this->builder->notification($device, $prepared, $language, $text));
			}
		}
		foreach ($dismissals as $notification) {
			foreach ($devices[$notification->getUser()] ?? [] as $device) {
				$add($device, $this->builder->dismissal($device, $notification->getApp(), $notification->getObjectType(),
					$notification->getObjectId(), $notification->getDateTime()->getTimestamp()));
			}
		}

		foreach ($this->firebase->send($messages) as $index => $result) {
			$this->handleResult($targets[$index], $result);
		}
	}

	/** Lets the responsible app check that the user may still see the notification. */
	private function prepare(INotification $notification, string $language): ?INotification {
		if ($notification->isValidParsed()) {
			return $notification;
		}
		$this->notificationManager->setPreparingPushNotification(true);
		try {
			return $this->notificationManager->prepare(clone $notification, $language);
		} catch (AlreadyProcessedException|IncompleteParsedNotificationException|\InvalidArgumentException) {
			return null;
		} finally {
			$this->notificationManager->setPreparingPushNotification(false);
		}
	}

	/** @return string one of the results of FirebaseClient */
	public function sendTest(Device $device, string $language): string {
		$result = $this->firebase->send([$this->address($device, $this->builder->test($device, $language))])[0];
		$this->handleResult($device, $result);
		return $result;
	}

	private function address(Device $device, array $message): array {
		return ['token' => $this->crypto->decrypt($device->getToken())] + $message;
	}

	private function handleResult(Device $device, string $result): void {
		if ($result === FirebaseClient::UNREGISTERED) {
			$this->mapper->deleteExpired($device->getId(), $device->getTokenHash());
		}
	}
}
