<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Service;

use OCP\Http\Client\IClientService;
use OCP\Http\Client\IPromise;
use OCP\Http\Client\IResponse;
use Psr\Log\LoggerInterface;

/** Talks to the Firebase Cloud Messaging HTTP v1 API. Never throws while sending. */
class FirebaseClient {
	public const SENT = 'sent';
	public const UNREGISTERED = 'unregistered';
	public const FAILED = 'failed';

	private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
	private const SEND_URL = 'https://fcm.googleapis.com/v1/projects/%s/messages:send';
	private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
	private const PARALLEL = 50;
	private const MAX_SECONDS = 5;
	private const PAUSE_SECONDS = 60;

	public function __construct(
		private ConfigService $config,
		private IClientService $clientService,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Sends the messages in parallel. Firebase must never hold up Nextcloud, so there is
	 * a time limit, and after an outage nothing is sent for a minute.
	 *
	 * @param array<int, array> $messages
	 * @return array<int, string> result for each key of $messages
	 */
	public function send(array $messages): array {
		$results = array_map(static fn (): string => self::FAILED, $messages);
		if ($messages === [] || $this->config->isPaused()) {
			return $results;
		}

		$unavailable = false;
		$deadline = microtime(true) + self::MAX_SECONDS;
		try {
			$accessToken = $this->config->accessToken() ?? $this->requestAccessToken();
			$client = $this->clientService->newClient();
			foreach (array_chunk($messages, self::PARALLEL, true) as $chunk) {
				if ($unavailable || microtime(true) > $deadline) {
					$this->logger->warning('Firebase is too slow, some notifications were not sent');
					break;
				}
				$promises = [];
				foreach ($chunk as $key => $message) {
					$promises[] = $client->postAsync($this->sendUrl(), $this->options($accessToken, ['message' => $message]))->then(
						function (IResponse $response) use ($key, &$results, &$unavailable): void {
							$results[$key] = $this->result($response);
							$status = $response->getStatusCode();
							$unavailable = $unavailable || $status === 429 || $status >= 500;
						},
					);
				}
				foreach ($promises as $promise) {
					$promise->wait(false);
					// Nextcloud calls rejection handlers too late, the state is always right.
					$unavailable = $unavailable || $promise->getState() === IPromise::STATE_REJECTED;
				}
			}
		} catch (\Throwable $e) {
			$unavailable = true;
			$this->logger->warning('Firebase could not be reached: ' . $e->getMessage());
		}
		if ($unavailable) {
			$this->config->pauseUntil(time() + self::PAUSE_SECONDS);
			$this->logger->warning('Firebase is not available, notifications are paused for ' . self::PAUSE_SECONDS . ' seconds');
		}
		return $results;
	}

	/**
	 * Checks key, project and permission with a message that Firebase only validates.
	 *
	 * @return ?string null if everything works, otherwise the error code of Google
	 */
	public function testConnection(): ?string {
		$this->config->clearAccessToken();
		$this->config->pauseUntil(0);
		try {
			$body = ['validate_only' => true, 'message' => ['topic' => 'connection-test', 'data' => ['type' => 'test']]];
			$response = $this->clientService->newClient()->post($this->sendUrl(), $this->options($this->requestAccessToken(), $body));
		} catch (FirebaseException $e) {
			return $e->getMessage();
		} catch (\Throwable $e) {
			$this->logger->warning('Firebase connection test failed: ' . $e->getMessage());
			return 'UNREACHABLE';
		}
		return $response->getStatusCode() === 200 ? null : $this->errorCode($response);
	}

	/** @throws FirebaseException */
	private function requestAccessToken(): string {
		$now = time();
		$input = $this->encode(['alg' => 'RS256', 'typ' => 'JWT']) . '.' . $this->encode([
			'iss' => $this->config->clientEmail(),
			'scope' => self::SCOPE,
			'aud' => self::TOKEN_URL,
			'iat' => $now,
			'exp' => $now + 3600,
		]);
		$key = openssl_pkey_get_private($this->config->privateKey());
		if ($key === false || !openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256)) {
			throw new FirebaseException('INVALID_KEY');
		}
		$response = $this->clientService->newClient()->post(self::TOKEN_URL, [
			'form_params' => [
				'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
				'assertion' => $input . '.' . $this->base64Url($signature),
			],
		] + $this->limits());
		$data = json_decode((string)$response->getBody(), true);
		if ($response->getStatusCode() !== 200 || !is_string($data['access_token'] ?? null)) {
			throw new FirebaseException($this->errorCode($response));
		}
		$this->config->saveAccessToken($data['access_token'], (int)($data['expires_in'] ?? 3600));
		return $data['access_token'];
	}

	private function result(IResponse $response): string {
		$status = $response->getStatusCode();
		if ($status === 200) {
			return self::SENT;
		}
		$code = $this->errorCode($response);
		if ($code === 'UNREGISTERED') {
			return self::UNREGISTERED;
		}
		if ($status === 401) {
			$this->config->clearAccessToken();
		}
		$this->logger->warning('Firebase rejected a notification: HTTP ' . $status . ' ' . $code);
		return self::FAILED;
	}

	/** Short error code from the answer, without any text that could contain a token. */
	private function errorCode(IResponse $response): string {
		$data = json_decode((string)$response->getBody(), true);
		$error = is_array($data) ? ($data['error'] ?? null) : null;
		$code = $error;
		if (is_array($error)) {
			$code = $error['status'] ?? null;
			foreach (is_array($error['details'] ?? null) ? $error['details'] : [] as $detail) {
				$code = $detail['errorCode'] ?? $code;
			}
		}
		return is_string($code) && preg_match('/^\w{1,64}$/D', $code) === 1 ? strtoupper($code) : 'HTTP_' . $response->getStatusCode();
	}

	private function sendUrl(): string {
		return sprintf(self::SEND_URL, $this->config->projectId());
	}

	private function options(#[\SensitiveParameter] string $accessToken, array $body): array {
		return [
			'headers' => ['Authorization' => 'Bearer ' . $accessToken],
			'json' => $body,
		] + $this->limits();
	}

	/**
	 * Switching redirects off completely would make the HTTP client of Nextcloud
	 * report the results of parallel requests too late.
	 */
	private function limits(): array {
		return ['connect_timeout' => 2, 'timeout' => 4, 'http_errors' => false, 'allow_redirects' => ['max' => 1, 'protocols' => ['https']]];
	}

	private function encode(array $data): string {
		return $this->base64Url(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
	}

	private function base64Url(string $data): string {
		return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
	}
}
