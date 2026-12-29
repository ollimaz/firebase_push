<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Service;

use OCA\FirebasePush\AppInfo\Application;
use OCA\FirebasePush\Db\Device;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;

/**
 * Builds the messages for the Firebase HTTP v1 API. MOBILE_INTEGRATION.md documents
 * the format. Names and texts are only included if the administration allows it.
 */
class MessageBuilder {
	public const TALK = 'spreed';
	private const VERSION = '1';
	private const CALL_TTL = 45;
	private const DEFAULT_TTL = 86400;

	public function __construct(private IFactory $l10nFactory) {
	}

	/** @param ?string $text parsed subject, or null to send references only */
	public function notification(Device $device, INotification $notification, string $language, ?string $text): array {
		$kind = $this->kind($notification);
		$data = [
			'type' => 'notification',
			'kind' => $kind,
			'app' => $notification->getApp(),
			'object_type' => $notification->getObjectType(),
			'object_id' => $notification->getObjectId(),
			'timestamp' => (string)$notification->getDateTime()->getTimestamp(),
		];
		if ($notification->getApp() === self::TALK) {
			$parameters = $notification->getMessageParameters();
			foreach (['commentId' => 'message_id', 'threadId' => 'thread_id'] as $source => $target) {
				if (is_scalar($parameters[$source] ?? null)) {
					$data[$target] = (string)$parameters[$source];
				}
			}
		}
		if ($text !== null) {
			$data['text'] = mb_strimwidth($text, 0, 500, '…');
		}

		$urgent = $notification->getApp() === self::TALK || $notification->isPriorityNotification();
		return $this->message($device, $data, $urgent, $kind === 'call' ? self::CALL_TTL : self::DEFAULT_TTL,
			$data['text'] ?? $this->genericText($kind, $language));
	}

	public function dismissal(Device $device, string $app, string $objectType, string $objectId, int $timestamp): array {
		$isCall = $app === self::TALK && $objectType === 'call';
		return $this->message($device, [
			'type' => 'dismiss',
			'app' => $app,
			'object_type' => $objectType,
			'object_id' => $objectId,
			'timestamp' => (string)$timestamp,
		], $isCall, $isCall ? self::CALL_TTL : self::DEFAULT_TTL, null);
	}

	public function test(Device $device, string $language): array {
		return $this->message($device, ['type' => 'test', 'timestamp' => (string)time()], true, 300,
			$this->l10nFactory->get(Application::APP_ID, $language)->t('Test notification'));
	}

	/**
	 * Android gets data only, so that the mobile app decides what to show. iOS does not
	 * wake up apps reliably for that and needs a visible text, which the notification
	 * service extension of the app can replace.
	 */
	private function message(Device $device, array $data, bool $urgent, int $ttl, ?string $alert): array {
		$message = ['data' => ['version' => self::VERSION, 'registration_id' => $device->getRegistrationId()] + $data];
		if ($device->getPlatform() === 'ios') {
			$message['apns'] = [
				'headers' => [
					'apns-push-type' => $alert === null ? 'background' : 'alert',
					'apns-priority' => $alert !== null && $urgent ? '10' : '5',
					'apns-expiration' => (string)(time() + $ttl),
				],
				'payload' => ['aps' => $alert === null
					? ['content-available' => 1]
					: ['alert' => ['body' => $alert], 'sound' => 'default', 'mutable-content' => 1]],
			];
		} else {
			$message['android'] = ['priority' => $urgent ? 'HIGH' : 'NORMAL', 'ttl' => $ttl . 's'];
		}
		return $message;
	}

	private function kind(INotification $notification): string {
		if ($notification->getApp() !== self::TALK) {
			return 'other';
		}
		$subject = $notification->getSubject();
		return match (true) {
			$subject === 'call' => 'call',
			$subject === 'chat' => 'message',
			$subject === 'reply' => 'reply',
			$subject === 'reaction' => 'reaction',
			$subject === 'mention', str_starts_with($subject, 'mention_') => 'mention',
			default => 'other',
		};
	}

	private function genericText(string $kind, string $language): string {
		$l = $this->l10nFactory->get(Application::APP_ID, $language);
		return match ($kind) {
			'call' => $l->t('Incoming call'),
			'message' => $l->t('New message'),
			'reply' => $l->t('New reply'),
			'reaction' => $l->t('New reaction'),
			'mention' => $l->t('You were mentioned'),
			default => $l->t('New notification'),
		};
	}
}
