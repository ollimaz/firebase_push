<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Tests\Unit;

use OCA\FirebasePush\Db\Device;
use OCA\FirebasePush\Db\DeviceMapper;
use OCA\FirebasePush\Service\DeviceService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DeviceServiceTest extends TestCase {
	private const ID = '11111111-2222-4333-8444-555555555555';
	private const TOKEN = 'firebase-token-abcdefgh';
	private DeviceMapper&MockObject $mapper;
	private DeviceService $service;

	protected function setUp(): void {
		$this->mapper = $this->createMock(DeviceMapper::class);
		$this->mapper->method('insert')->willReturnArgument(0);
		$this->mapper->method('update')->willReturnArgument(0);
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(static fn (string $v): string => 'encrypted:' . strlen($v));
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn('reg1');
		$this->service = new DeviceService($this->mapper, $crypto, $random);
	}

	public function testNewDeviceReplacesOtherAccountsAndHidesToken(): void {
		$this->mapper->method('findForUser')->willThrowException(new DoesNotExistException(''));
		$this->mapper->method('findAllForUser')->willReturn([]);
		$this->mapper->expects(self::once())->method('deleteOthersWithToken')->with(hash('sha256', self::TOKEN), 'alice', self::ID);
		$this->mapper->expects(self::once())->method('insert');

		$device = $this->service->register('alice', strtoupper(self::ID), self::TOKEN, 'android', " My\n\x00phone ", 7);

		self::assertSame('alice', $device->getUserId());
		self::assertSame('My phone', $device->getName());
		self::assertSame(7, $device->getAuthTokenId());
		self::assertStringNotContainsString(self::TOKEN, serialize($device));
		self::assertArrayNotHasKey('token', $device->jsonSerialize());
	}

	public function testTokenRotationKeepsTheDevice(): void {
		$device = new Device();
		$device->setId(5);
		$device->setRegistrationId('old-reg');
		$device->setTokenHash('old');
		$this->mapper->method('findForUser')->with('alice', self::ID)->willReturn($device);
		$this->mapper->method('findAllForUser')->willReturn([$device]);
		$this->mapper->expects(self::never())->method('insert');
		$this->mapper->expects(self::once())->method('update');

		$result = $this->service->register('alice', self::ID, self::TOKEN, 'ios', null, null);

		self::assertSame('old-reg', $result->getRegistrationId());
		self::assertSame(hash('sha256', self::TOKEN), $result->getTokenHash());
	}

	#[DataProvider('invalidInput')]
	public function testRejectsInvalidInput(string $id, string $token, string $platform): void {
		$this->mapper->expects(self::never())->method('deleteOthersWithToken');
		$this->expectException(\InvalidArgumentException::class);
		$this->service->register('alice', $id, $token, $platform, null, null);
	}

	public static function invalidInput(): array {
		return [
			'installation id' => ['../../etc', self::TOKEN, 'android'],
			'short token' => [self::ID, 'short', 'android'],
			'token with line break' => [self::ID, self::TOKEN . "\n", 'android'],
			'platform' => [self::ID, self::TOKEN, 'windows'],
		];
	}

	public function testUnregisterCanBeRepeated(): void {
		$this->mapper->method('findForUser')->willThrowException(new DoesNotExistException(''));
		$this->mapper->expects(self::never())->method('delete');
		$this->service->unregister('alice', self::ID);
	}
}
