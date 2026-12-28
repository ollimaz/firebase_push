<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Service;

use OCA\FirebasePush\Capabilities;
use OCA\FirebasePush\Db\Device;
use OCA\FirebasePush\Db\DeviceMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception as DbException;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;

class DeviceService {
	private const MAX_DEVICES = 20;

	public function __construct(
		private DeviceMapper $mapper,
		private ICrypto $crypto,
		private ISecureRandom $random,
	) {
	}

	/**
	 * Creates the device or updates it. A Firebase token belongs to one account only:
	 * the last login on a phone wins and the previous account no longer gets pushes there.
	 *
	 * @throws \InvalidArgumentException
	 */
	public function register(string $userId, string $installationId, #[\SensitiveParameter] string $token, string $platform, ?string $name, ?int $authTokenId): Device {
		$installationId = $this->normalizeInstallationId($installationId);
		if (preg_match('/^[\x21-\x7E]{20,4096}$/D', $token) !== 1) {
			throw new \InvalidArgumentException('Invalid Firebase token');
		}
		if (!in_array($platform, Capabilities::PLATFORMS, true)) {
			throw new \InvalidArgumentException('Invalid platform');
		}
		$name = mb_substr(trim((string)preg_replace('/[\p{C}\s]+/u', ' ', $name ?? '')), 0, 64);

		try {
			$device = $this->save($userId, $installationId, $token, $platform, $name, $authTokenId);
		} catch (DbException $e) {
			if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
			// A parallel request registered the same device first, so this is an update now.
			$device = $this->save($userId, $installationId, $token, $platform, $name, $authTokenId);
		}

		foreach (array_slice($this->mapper->findAllForUser($userId), self::MAX_DEVICES) as $old) {
			if ($old->getInstallationId() !== $installationId) {
				$this->mapper->delete($old);
			}
		}
		return $device;
	}

	private function save(string $userId, string $installationId, #[\SensitiveParameter] string $token, string $platform, string $name, ?int $authTokenId): Device {
		$hash = hash('sha256', $token);
		$this->mapper->deleteOthersWithToken($hash, $userId, $installationId);

		try {
			$device = $this->mapper->findForUser($userId, $installationId);
		} catch (DoesNotExistException) {
			$device = new Device();
			$device->setUserId($userId);
			$device->setInstallationId($installationId);
			$device->setRegistrationId($this->random->generate(32, ISecureRandom::CHAR_ALPHANUMERIC));
			$device->setCreatedAt(time());
		}
		if ($device->getTokenHash() !== $hash) {
			$device->setToken($this->crypto->encrypt($token));
			$device->setTokenHash($hash);
		}
		$device->setPlatform($platform);
		$device->setName($name === '' ? null : $name);
		$device->setAuthTokenId($authTokenId);
		$device->setUpdatedAt(time());
		return $device->getId() === null ? $this->mapper->insert($device) : $this->mapper->update($device);
	}

	/** @return Device[] */
	public function list(string $userId): array {
		return $this->mapper->findAllForUser($userId);
	}

	/**
	 * @throws DoesNotExistException also when the device belongs to somebody else
	 * @throws \InvalidArgumentException
	 */
	public function get(string $userId, string $installationId): Device {
		return $this->mapper->findForUser($userId, $this->normalizeInstallationId($installationId));
	}

	/** Removing a device that is already gone is fine, so that a logout can be repeated. */
	public function unregister(string $userId, string $installationId): void {
		try {
			$this->mapper->delete($this->get($userId, $installationId));
		} catch (DoesNotExistException) {
		}
	}

	private function normalizeInstallationId(string $id): string {
		$id = strtolower($id);
		if (preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $id) !== 1) {
			throw new \InvalidArgumentException('Invalid installation id');
		}
		return $id;
	}
}
