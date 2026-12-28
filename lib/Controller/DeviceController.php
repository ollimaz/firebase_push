<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Controller;

use OCA\FirebasePush\AppInfo\Application;
use OCA\FirebasePush\Capabilities;
use OCA\FirebasePush\Service\ConfigService;
use OCA\FirebasePush\Service\DeviceService;
use OCA\FirebasePush\Service\FirebaseClient;
use OCA\FirebasePush\Service\PushQueue;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUserSession;
use OCP\L10N\IFactory;

/** API for the mobile app. The account always comes from the login, never from the request. */
class DeviceController extends OCSController {
	public function __construct(
		IRequest $request,
		private DeviceService $devices,
		private ConfigService $config,
		private Capabilities $capabilities,
		private PushQueue $queue,
		private IUserSession $userSession,
		private ISession $session,
		private IFactory $l10nFactory,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function status(): DataResponse {
		return new DataResponse($this->capabilities->describe());
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		return new DataResponse($this->devices->list($this->userId()));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 3600)]
	public function register(string $installationId, #[\SensitiveParameter] string $token, string $platform, ?string $name = null): DataResponse {
		$authTokenId = $this->session->get('token-id');
		try {
			$device = $this->devices->register($this->userId(), $installationId, $token, $platform, $name,
				is_int($authTokenId) ? $authTokenId : null);
		} catch (\InvalidArgumentException $e) {
			return $this->error($e->getMessage(), Http::STATUS_BAD_REQUEST);
		}
		return new DataResponse($device);
	}

	#[NoAdminRequired]
	public function unregister(string $installationId): DataResponse {
		try {
			$this->devices->unregister($this->userId(), $installationId);
		} catch (\InvalidArgumentException $e) {
			return $this->error($e->getMessage(), Http::STATUS_BAD_REQUEST);
		}
		return new DataResponse([]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 600)]
	public function test(string $installationId): DataResponse {
		if (!$this->config->isReady()) {
			return $this->error('Firebase is not configured', Http::STATUS_PRECONDITION_FAILED);
		}
		try {
			$device = $this->devices->get($this->userId(), $installationId);
		} catch (\InvalidArgumentException $e) {
			return $this->error($e->getMessage(), Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return $this->error('Device not found', Http::STATUS_NOT_FOUND);
		}
		return match ($this->queue->sendTest($device, $this->l10nFactory->getUserLanguage($this->userSession->getUser()))) {
			FirebaseClient::SENT => new DataResponse([]),
			FirebaseClient::UNREGISTERED => $this->error('Firebase no longer knows this device', Http::STATUS_GONE),
			default => $this->error('Firebase did not accept the notification', Http::STATUS_BAD_GATEWAY),
		};
	}

	private function userId(): string {
		return $this->userSession->getUser()->getUID();
	}

	private function error(string $message, int $status): DataResponse {
		return new DataResponse(['error' => $message], $status);
	}
}
