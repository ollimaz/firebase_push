<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Settings;

use OCA\FirebasePush\AppInfo\Application;
use OCA\FirebasePush\Service\ConfigService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\Settings\ISettings;

class AdminPage implements ISettings {
	public function __construct(private ConfigService $config, private IInitialState $initialState) {
	}

	public function getForm(): TemplateResponse {
		$this->initialState->provideInitialState('admin', $this->config->forAdmin());
		return new TemplateResponse(Application::APP_ID, 'settings-admin');
	}

	public function getSection(): string {
		return Application::APP_ID;
	}

	public function getPriority(): int {
		return 50;
	}
}
