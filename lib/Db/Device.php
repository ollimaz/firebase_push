<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * @method string getUserId()
 * @method void setUserId(string $v)
 * @method string getInstallationId()
 * @method void setInstallationId(string $v)
 * @method string getRegistrationId()
 * @method void setRegistrationId(string $v)
 * @method string getToken()
 * @method void setToken(string $v)
 * @method string getTokenHash()
 * @method void setTokenHash(string $v)
 * @method string getPlatform()
 * @method void setPlatform(string $v)
 * @method ?string getName()
 * @method void setName(?string $v)
 * @method ?int getAuthTokenId()
 * @method void setAuthTokenId(?int $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $v)
 */
class Device extends Entity implements \JsonSerializable {
	protected string $userId = '';
	protected string $installationId = '';
	/** Random id that is sent along with every push instead of the user id */
	protected string $registrationId = '';
	/** Firebase token, encrypted */
	protected string $token = '';
	protected string $tokenHash = '';
	protected string $platform = '';
	protected ?string $name = null;
	protected ?int $authTokenId = null;
	protected int $createdAt = 0;
	protected int $updatedAt = 0;

	public function __construct() {
		$this->addType('authTokenId', Types::BIGINT);
		$this->addType('createdAt', Types::BIGINT);
		$this->addType('updatedAt', Types::BIGINT);
	}

	/** The Firebase token stays on the server, clients never get it back. */
	public function jsonSerialize(): array {
		return [
			'installationId' => $this->installationId,
			'registrationId' => $this->registrationId,
			'platform' => $this->platform,
			'name' => $this->name,
			'createdAt' => $this->createdAt,
			'updatedAt' => $this->updatedAt,
		];
	}
}
