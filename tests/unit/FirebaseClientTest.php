<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Tests\Unit;

use OCA\FirebasePush\Service\ConfigService;
use OCA\FirebasePush\Service\FirebaseClient;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IPromise;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class FirebaseClientTest extends TestCase {
	private ConfigService&MockObject $config;
	private IClient&MockObject $http;
	private FirebaseClient $client;

	protected function setUp(): void {
		$this->config = $this->createMock(ConfigService::class);
		$this->config->method('projectId')->willReturn('my-project');
		$this->http = $this->createMock(IClient::class);
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($this->http);
		$this->client = new FirebaseClient($this->config, $service, $this->createMock(LoggerInterface::class));
	}

	/** @param array{int, string}|null $answer status and body, or null if the request fails */
	private function promise(?array $answer): IPromise {
		$promise = $this->createMock(IPromise::class);
		$promise->method('getState')->willReturn($answer === null ? IPromise::STATE_REJECTED : IPromise::STATE_FULFILLED);
		$promise->method('then')->willReturnCallback(function (callable $done) use ($promise, $answer): IPromise {
			if ($answer !== null) {
				$response = $this->createMock(IResponse::class);
				$response->method('getStatusCode')->willReturn($answer[0]);
				$response->method('getBody')->willReturn($answer[1]);
				$done($response);
			}
			return $promise;
		});
		return $promise;
	}

	public function testReportsTheResultOfEachMessage(): void {
		$this->config->method('accessToken')->willReturn('access');
		$this->config->expects(self::never())->method('pauseUntil');
		$this->http->expects(self::exactly(3))->method('postAsync')
			->with('https://fcm.googleapis.com/v1/projects/my-project/messages:send')
			->willReturnOnConsecutiveCalls(
				$this->promise([200, '{"name":"x"}']),
				$this->promise([404, '{"error":{"status":"NOT_FOUND","details":[{"errorCode":"UNREGISTERED"}]}}']),
				// Without the error code of Firebase the project may be wrong, not the device.
				$this->promise([404, '{"error":{"status":"NOT_FOUND"}}']),
			);
		self::assertSame(['sent', 'unregistered', 'failed'], $this->client->send([['token' => 'a'], ['token' => 'b'], ['token' => 'c']]));
	}

	public function testPausesAfterAFailedRequest(): void {
		$this->config->method('accessToken')->willReturn('access');
		$this->config->expects(self::once())->method('pauseUntil')->with(self::greaterThan(time()));
		$this->http->method('postAsync')->willReturn($this->promise(null));
		self::assertSame(['failed'], $this->client->send([['token' => 'a']]));
	}

	public function testSendsNothingWhilePaused(): void {
		$this->config->method('isPaused')->willReturn(true);
		$this->http->expects(self::never())->method('postAsync');
		self::assertSame(['failed'], $this->client->send([['token' => 'a']]));
	}

	public function testUnreadableKeyIsReportedAndNeverThrown(): void {
		$this->config->method('privateKey')->willReturn('broken');
		self::assertSame(['failed'], $this->client->send([['token' => 'a']]));
		self::assertSame('INVALID_KEY', $this->client->testConnection());
	}
}
