<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Tests\Unit;

use OCA\FirebasePush\Db\Device;
use OCA\FirebasePush\Service\MessageBuilder;
use OCP\IL10N;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MessageBuilderTest extends TestCase {
	private MessageBuilder $builder;

	protected function setUp(): void {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l);
		$this->builder = new MessageBuilder($factory);
	}

	private function device(string $platform): Device {
		$device = new Device();
		$device->setUserId('alice');
		$device->setRegistrationId('reg1');
		$device->setPlatform($platform);
		return $device;
	}

	private function talk(string $subject, string $objectType = 'chat'): INotification {
		$n = $this->createMock(INotification::class);
		$n->method('getApp')->willReturn('spreed');
		$n->method('getUser')->willReturn('alice');
		$n->method('getSubject')->willReturn($subject);
		$n->method('getObjectType')->willReturn($objectType);
		$n->method('getObjectId')->willReturn('room1');
		$n->method('getMessageParameters')->willReturn(['commentId' => '42']);
		$n->method('getDateTime')->willReturn(new \DateTime('@1000'));
		return $n;
	}

	public function testSendsReferencesOnlyByDefault(): void {
		$message = $this->builder->notification($this->device('android'), $this->talk('chat'), 'en', null);
		self::assertSame([
			'version' => '1', 'registration_id' => 'reg1', 'type' => 'notification', 'kind' => 'message', 'app' => 'spreed',
			'object_type' => 'chat', 'object_id' => 'room1', 'timestamp' => '1000', 'message_id' => '42',
		], $message['data']);
		self::assertStringNotContainsString('alice', json_encode($message));
		self::assertSame('HIGH', $message['android']['priority']);
	}

	public function testIncludesShortenedText(): void {
		$message = $this->builder->notification($this->device('ios'), $this->talk('chat'), 'en', str_repeat('ä', 900));
		self::assertSame(500, mb_strlen($message['data']['text']));
		self::assertSame($message['data']['text'], $message['apns']['payload']['aps']['alert']['body']);
	}

	#[DataProvider('kinds')]
	public function testKind(string $subject, string $kind): void {
		$message = $this->builder->notification($this->device('android'), $this->talk($subject), 'en', null);
		self::assertSame($kind, $message['data']['kind']);
	}

	public static function kinds(): array {
		return [['call', 'call'], ['chat', 'message'], ['reply', 'reply'], ['reaction', 'reaction'], ['mention', 'mention'],
			['mention_direct', 'mention'], ['mention_all', 'mention'], ['invitation', 'other']];
	}

	#[DataProvider('priorities')]
	public function testOnlyPriorityNotificationsOfOtherAppsAreUrgent(bool $priority, string $android, string $ios): void {
		$n = $this->createMock(INotification::class);
		$n->method('getApp')->willReturn('twofactor_nextcloud_notification');
		$n->method('getObjectType')->willReturn('2fa_id');
		$n->method('getObjectId')->willReturn('7');
		$n->method('getDateTime')->willReturn(new \DateTime('@1000'));
		$n->method('isPriorityNotification')->willReturn($priority);
		self::assertSame($android, $this->builder->notification($this->device('android'), $n, 'en', null)['android']['priority']);
		self::assertSame($ios, $this->builder->notification($this->device('ios'), $n, 'en', null)['apns']['headers']['apns-priority']);
	}

	public static function priorities(): array {
		return [[true, 'HIGH', '10'], [false, 'NORMAL', '5']];
	}

	public function testCallsExpireQuickly(): void {
		$message = $this->builder->notification($this->device('android'), $this->talk('call', 'call'), 'en', null);
		self::assertSame('45s', $message['android']['ttl']);
	}

	public function testDismissalIsSilentOnIos(): void {
		$message = $this->builder->dismissal($this->device('ios'), 'spreed', 'call', 'room1', 1000);
		self::assertSame('background', $message['apns']['headers']['apns-push-type']);
		self::assertSame('5', $message['apns']['headers']['apns-priority']);
		self::assertSame(['content-available' => 1], $message['apns']['payload']['aps']);
	}
}
