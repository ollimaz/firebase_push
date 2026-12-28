<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush;

use OCA\FirebasePush\Service\ConfigService;
use OCP\Capabilities\ICapability;

class Capabilities implements ICapability {
	public const API_VERSIONS = ['v1'];
	public const FEATURES = ['talk-messages', 'talk-mentions', 'talk-calls', 'dismiss', 'test'];
	public const PLATFORMS = ['android', 'ios'];

	public function __construct(private ConfigService $config) {
	}

	/** @return array{firebase_push: array<string, mixed>} */
	public function getCapabilities(): array {
		return ['firebase_push' => $this->describe()];
	}

	/** @return array<string, mixed> */
	public function describe(): array {
		return [
			'available' => $this->config->isReady(),
			'api-versions' => self::API_VERSIONS,
			'features' => self::FEATURES,
			'platforms' => self::PLATFORMS,
			'includes-text' => $this->config->includesText(),
			'talk-only' => $this->config->isTalkOnly(),
		];
	}
}
