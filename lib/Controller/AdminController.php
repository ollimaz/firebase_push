<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Controller;

use OCA\FirebasePush\AppInfo\Application;
use OCA\FirebasePush\Service\ConfigService;
use OCA\FirebasePush\Service\FirebaseClient;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IL10N;
use OCP\IRequest;

/** Only for administrators, because no method allows anybody else. */
class AdminController extends OCSController {
	public function __construct(
		IRequest $request,
		private ConfigService $config,
		private FirebaseClient $firebase,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[PasswordConfirmationRequired]
	public function saveCredentials(#[\SensitiveParameter] string $serviceAccount): DataResponse {
		try {
			$this->config->saveServiceAccount($serviceAccount);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $this->l->t($e->getMessage())], Http::STATUS_BAD_REQUEST);
		}
		return new DataResponse($this->config->forAdmin());
	}

	#[PasswordConfirmationRequired]
	public function deleteCredentials(): DataResponse {
		$this->config->deleteServiceAccount();
		return new DataResponse($this->config->forAdmin());
	}

	#[PasswordConfirmationRequired]
	public function saveOptions(bool $includeText, bool $talkOnly): DataResponse {
		$this->config->saveOptions($includeText, $talkOnly);
		return new DataResponse($this->config->forAdmin());
	}

	public function test(): DataResponse {
		if (!$this->config->isReady()) {
			return new DataResponse(['error' => $this->l->t('Firebase is not configured')], Http::STATUS_PRECONDITION_FAILED);
		}
		$code = $this->firebase->testConnection();
		if ($code === null) {
			return new DataResponse([]);
		}
		$message = match ($code) {
			'UNREACHABLE' => $this->l->t('Google cannot be reached from this server'),
			'INVALID_GRANT', 'INVALID_KEY' => $this->l->t('Google rejected the key. Create a new one in the Firebase console.'),
			'PERMISSION_DENIED' => $this->l->t('The service account may not send messages, or the Cloud Messaging API is switched off'),
			default => $this->l->t('Google answered with an error'),
		};
		return new DataResponse(['error' => $message . ' (' . $code . ')'], Http::STATUS_BAD_GATEWAY);
	}
}
