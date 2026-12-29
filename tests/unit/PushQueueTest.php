<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Tests\Unit;

use OCA\FirebasePush\Db\Device;
use OCA\FirebasePush\Db\DeviceMapper;
use OCA\FirebasePush\Service\ConfigService;
use OCA\FirebasePush\Service\FirebaseClient;
use OCA\FirebasePush\Service\MessageBuilder;
use OCA\FirebasePush\Service\PushQueue;
use OCP\IDBConnection;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\AlreadyProcessedException;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use OCP\Security\ICrypto;
use OCP\UserStatus\IManager as IUserStatusManager;
use OCP\UserStatus\IUserStatus;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PushQueueTest extends TestCase {
	private ConfigService&MockObject $config;
	private DeviceMapper&MockObject $mapper;
	private FirebaseClient&MockObject $firebase;
	private IManager&MockObject $manager;
	private IUserStatusManager&MockObject $statuses;
	private LoggerInterface&MockObject $logger;
	private PushQueue $queue;
	/** @var array[] messages of each request to Firebase */
	private array $sent = [];
	private string $result = FirebaseClient::SENT;

	protected function setUp(): void {
		$this->config = $this->createMock(ConfigService::class);
		$this->config->method('isReady')->willReturn(true);
		$device = new Device();
		$device->setId(3);
		$device->setUserId('alice');
		$device->setTokenHash('hash');
		$device->setPlatform('android');
		$this->mapper = $this->createMock(DeviceMapper::class);
		$this->mapper->method('findByUsers')->willReturnCallback(static fn (array $ids): array => in_array('alice', $ids, true) ? ['alice' => [$device]] : []);
		$this->firebase = $this->createMock(FirebaseClient::class);
		$this->firebase->method('send')->willReturnCallback(function (array $messages): array {
			$this->sent[] = array_column($messages, 'data');
			return array_map(fn (): string => $this->result, $messages);
		});
		$this->manager = $this->createMock(IManager::class);
		$this->statuses = $this->createMock(IUserStatusManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$l10n = $this->createMock(IFactory::class);
		$l10n->method('get')->willReturn($l);
		$l10n->method('getUserLanguage')->willReturn('en');
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(true);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($user);
		$this->queue = new PushQueue($this->config, $this->mapper, new MessageBuilder($l10n), $this->firebase, $this->manager, $users,
			$this->statuses, $l10n, $this->createMock(ICrypto::class), $this->createMock(IDBConnection::class), $this->logger);
	}

	private function call(string $user = 'alice', int $time = 1000, bool $priority = false): INotification {
		$n = $this->createMock(INotification::class);
		$n->method('getApp')->willReturn('spreed');
		$n->method('getUser')->willReturn($user);
		$n->method('getSubject')->willReturn('call');
		$n->method('getObjectType')->willReturn('call');
		$n->method('getObjectId')->willReturn('room1');
		$n->method('getDateTime')->willReturn(new \DateTime('@' . $time));
		$n->method('isPriorityNotification')->willReturn($priority);
		return $n;
	}

	private function preparesEverything(): void {
		$this->manager->method('prepare')->willReturnArgument(0);
	}

	private function setDoNotDisturb(): void {
		$status = $this->createMock(IUserStatus::class);
		$status->method('getStatus')->willReturn(IUserStatus::DND);
		$this->statuses->method('getUserStatuses')->willReturn(['alice' => $status]);
	}

	public function testDeferredNotificationsAreSentOnFlush(): void {
		$this->preparesEverything();
		$this->mapper->expects(self::once())->method('findByUsers');
		$this->queue->defer();
		$this->queue->notify($this->call());
		$this->queue->notify($this->call('bob'));
		self::assertSame([], $this->sent);
		$this->queue->flush();
		self::assertCount(1, $this->sent);
		self::assertCount(1, $this->sent[0]);
		self::assertSame('call', $this->sent[0][0]['kind']);
	}

	public function testRingingAgainDropsTheOldRemoval(): void {
		$this->preparesEverything();
		$this->queue->defer();
		$this->queue->dismiss($this->call());
		$this->queue->notify($this->call('alice', 2000));
		$this->queue->flush();
		self::assertSame(['notification'], array_column($this->sent[0], 'type'));
	}

	public function testRemovalsOfOneObjectAreCombined(): void {
		$this->queue->defer();
		$this->queue->dismiss($this->call('alice', 3000));
		$this->queue->dismiss($this->call('alice', 1000));
		$this->queue->flush();
		self::assertCount(1, $this->sent[0]);
		self::assertSame('3000', $this->sent[0][0]['timestamp']);
	}

	public function testDoNotDisturbIsRespected(): void {
		$this->preparesEverything();
		$this->setDoNotDisturb();
		$this->queue->notify($this->call());
		self::assertSame([[]], $this->sent);
	}

	public function testPrioritySetWhilePreparingPassesDoNotDisturb(): void {
		$this->manager->method('prepare')->willReturn($this->call('alice', 1000, true));
		$this->setDoNotDisturb();
		$this->queue->notify($this->call());
		self::assertCount(1, $this->sent[0]);
	}

	public function testPriorityNotificationsPassDoNotDisturb(): void {
		$this->preparesEverything();
		$this->setDoNotDisturb();
		$this->queue->notify($this->call('alice', 1000, true));
		self::assertCount(1, $this->sent[0]);
	}

	public function testOutdatedNotificationIsNotSentAndFlagIsReset(): void {
		$this->manager->method('prepare')->willThrowException(new AlreadyProcessedException());
		$flags = [];
		$this->manager->method('setPreparingPushNotification')->willReturnCallback(static function (bool $flag) use (&$flags): void {
			$flags[] = $flag;
		});
		$this->queue->notify($this->call());
		self::assertSame([[]], $this->sent);
		self::assertSame([true, false], $flags);
	}

	public function testUnregisteredDeviceIsRemoved(): void {
		$this->preparesEverything();
		$this->result = FirebaseClient::UNREGISTERED;
		$this->mapper->expects(self::once())->method('deleteExpired')->with(3, 'hash');
		$this->queue->notify($this->call());
	}

	public function testErrorsNeverReachTheCaller(): void {
		$this->manager->method('prepare')->willThrowException(new \RuntimeException('broken'));
		$this->logger->expects(self::once())->method('error');
		$this->queue->notify($this->call());
		self::assertSame([], $this->sent);
	}
}
