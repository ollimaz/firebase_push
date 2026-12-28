<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

return [
	'ocs' => [
		['name' => 'Device#status', 'url' => '/api/v1/status', 'verb' => 'GET'],
		['name' => 'Device#index', 'url' => '/api/v1/devices', 'verb' => 'GET'],
		['name' => 'Device#register', 'url' => '/api/v1/devices/{installationId}', 'verb' => 'PUT'],
		['name' => 'Device#unregister', 'url' => '/api/v1/devices/{installationId}', 'verb' => 'DELETE'],
		['name' => 'Device#test', 'url' => '/api/v1/devices/{installationId}/test', 'verb' => 'POST'],
		['name' => 'Admin#saveCredentials', 'url' => '/admin/credentials', 'verb' => 'PUT'],
		['name' => 'Admin#deleteCredentials', 'url' => '/admin/credentials', 'verb' => 'DELETE'],
		['name' => 'Admin#saveOptions', 'url' => '/admin/options', 'verb' => 'PUT'],
		['name' => 'Admin#test', 'url' => '/admin/test', 'verb' => 'POST'],
	],
];
