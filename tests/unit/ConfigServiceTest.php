<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Tests\Unit;

use OCA\FirebasePush\Service\ConfigService;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ConfigServiceTest extends TestCase {
	private IAppConfig&MockObject $appConfig;
	private ConfigService $service;
	private array $account;

	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->service = new ConfigService($this->appConfig, $this->createMock(IConfig::class));
		openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $key);
		$this->account = [
			'type' => 'service_account',
			'project_id' => 'my-project',
			'client_email' => 'push@my-project.iam.gserviceaccount.com',
			'private_key' => $key,
		];
	}

	public function testPrivateKeyIsStoredAsSensitive(): void {
		$stored = [];
		$this->appConfig->method('setValueString')->willReturnCallback(static function (string $app, string $key, string $value, bool $lazy = false, bool $sensitive = false) use (&$stored): bool {
			$stored[$key] = $sensitive;
			return true;
		});
		$this->service->saveServiceAccount(json_encode($this->account));
		self::assertSame(['private_key' => true, 'client_email' => false, 'project_id' => false], $stored);
	}

	public function testRejectsUnusableFiles(): void {
		$this->appConfig->expects(self::never())->method('setValueString');
		foreach ([
			'no json',
			json_encode(['type' => 'authorized_user'] + $this->account),
			json_encode(['project_id' => '../other'] + $this->account),
			json_encode(['client_email' => 'someone@example.com'] + $this->account),
			json_encode(['private_key' => 'file:///etc/passwd'] + $this->account),
			json_encode(['private_key' => ['x']] + $this->account),
		] as $json) {
			try {
				$this->service->saveServiceAccount($json);
				self::fail('Accepted: ' . $json);
			} catch (\InvalidArgumentException) {
				$this->addToAssertionCount(1);
			}
		}
	}
}
