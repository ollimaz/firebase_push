<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @extends QBMapper<Device> */
class DeviceMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'firebase_push_devices', Device::class);
	}

	/** @throws DoesNotExistException */
	public function findForUser(string $userId, string $installationId): Device {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('installation_id', $qb->createNamedParameter($installationId)));
		return $this->findEntity($qb);
	}

	/** @return Device[] most recently registered first */
	public function findAllForUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('updated_at', 'DESC')->addOrderBy('id', 'DESC');
		return $this->findEntities($qb);
	}

	/**
	 * @param string[] $userIds
	 * @return array<string, Device[]> devices by user id
	 */
	public function findByUsers(array $userIds): array {
		$devices = [];
		foreach (array_chunk($userIds, 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from($this->getTableName())
				->where($qb->expr()->in('user_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_STR_ARRAY)));
			foreach ($this->findEntities($qb) as $device) {
				$devices[$device->getUserId()][] = $device;
			}
		}
		return $devices;
	}

	/** Remove every other registration of the same Firebase token, for example of a previous account. */
	public function deleteOthersWithToken(string $tokenHash, string $userId, string $installationId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('token_hash', $qb->createNamedParameter($tokenHash)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->neq('user_id', $qb->createNamedParameter($userId)),
				$qb->expr()->neq('installation_id', $qb->createNamedParameter($installationId)),
			));
		$qb->executeStatement();
	}

	/** Only removes the row while it still has the rejected token, so a rotated token survives. */
	public function deleteExpired(int $id, string $tokenHash): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('token_hash', $qb->createNamedParameter($tokenHash)));
		$qb->executeStatement();
	}

	public function deleteForUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$qb->executeStatement();
	}

	public function deleteForAuthToken(int $authTokenId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('auth_token_id', $qb->createNamedParameter($authTokenId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}
}
