<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Service;

use OCA\FirebasePush\AppInfo\Application;
use OCP\IAppConfig;
use OCP\IConfig;

/** Settings of the app. Nextcloud encrypts the values that are marked as sensitive. */
class ConfigService {
	private const APP = Application::APP_ID;

	public function __construct(
		private IAppConfig $appConfig,
		private IConfig $config,
	) {
	}

	public function isConfigured(): bool {
		return $this->projectId() !== '';
	}

	public function isReady(): bool {
		return $this->isConfigured() && $this->config->getSystemValueBool('has_internet_connection', true);
	}

	public function projectId(): string {
		return $this->appConfig->getValueString(self::APP, 'project_id');
	}

	public function clientEmail(): string {
		return $this->appConfig->getValueString(self::APP, 'client_email');
	}

	public function privateKey(): string {
		return $this->appConfig->getValueString(self::APP, 'private_key', lazy: true);
	}

	/**
	 * Stores only the three values that are needed. The URLs in the file are ignored
	 * on purpose, the app always talks to the fixed Google addresses.
	 *
	 * @throws \InvalidArgumentException
	 */
	public function saveServiceAccount(#[\SensitiveParameter] string $json): void {
		$data = strlen($json) <= 20000 ? json_decode($json, true) : null;
		if (!is_array($data) || ($data['type'] ?? null) !== 'service_account') {
			throw new \InvalidArgumentException('This is not a service account file');
		}
		$projectId = $data['project_id'] ?? null;
		$email = $data['client_email'] ?? null;
		$key = $data['private_key'] ?? null;
		// Without the check of the first characters OpenSSL would also open file:// paths.
		if (!is_string($projectId) || preg_match('/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/D', $projectId) !== 1
			|| !is_string($email) || preg_match('/^[a-z0-9.@-]{1,200}\.gserviceaccount\.com$/D', $email) !== 1
			|| !is_string($key) || !str_starts_with($key, '-----BEGIN ') || openssl_pkey_get_private($key) === false) {
			throw new \InvalidArgumentException('The service account file is incomplete');
		}
		$this->appConfig->setValueString(self::APP, 'private_key', $key, lazy: true, sensitive: true);
		$this->appConfig->setValueString(self::APP, 'client_email', $email);
		$this->appConfig->setValueString(self::APP, 'project_id', $projectId);
		$this->clearAccessToken();
		$this->pauseUntil(0);
	}

	public function deleteServiceAccount(): void {
		foreach (['project_id', 'client_email', 'private_key', 'access_token', 'paused_until'] as $key) {
			$this->appConfig->deleteKey(self::APP, $key);
		}
	}

	public function accessToken(): ?string {
		$data = json_decode($this->appConfig->getValueString(self::APP, 'access_token', lazy: true), true);
		return is_array($data) && $data['expires'] > time() + 300 ? $data['token'] : null;
	}

	public function saveAccessToken(#[\SensitiveParameter] string $token, int $lifetime): void {
		$value = json_encode(['token' => $token, 'expires' => time() + $lifetime], JSON_THROW_ON_ERROR);
		$this->appConfig->setValueString(self::APP, 'access_token', $value, lazy: true, sensitive: true);
	}

	public function clearAccessToken(): void {
		$this->appConfig->deleteKey(self::APP, 'access_token');
	}

	public function isPaused(): bool {
		return $this->appConfig->getValueInt(self::APP, 'paused_until', lazy: true) > time();
	}

	public function pauseUntil(int $time): void {
		$this->appConfig->setValueInt(self::APP, 'paused_until', $time, lazy: true);
	}

	public function includesText(): bool {
		return $this->appConfig->getValueBool(self::APP, 'include_text');
	}

	public function isTalkOnly(): bool {
		return $this->appConfig->getValueBool(self::APP, 'talk_only');
	}

	public function saveOptions(bool $includeText, bool $talkOnly): void {
		$this->appConfig->setValueBool(self::APP, 'include_text', $includeText);
		$this->appConfig->setValueBool(self::APP, 'talk_only', $talkOnly);
	}

	/** @return array<string, mixed> without any secret */
	public function forAdmin(): array {
		return [
			'configured' => $this->isConfigured(),
			'projectId' => $this->projectId(),
			'clientEmail' => $this->clientEmail(),
			'includeText' => $this->includesText(),
			'talkOnly' => $this->isTalkOnly(),
		];
	}
}
