<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

require_once __DIR__ . '/../vendor/autoload.php';

// The package nextcloud/ocp has the public interfaces of Nextcloud, but no autoloader.
spl_autoload_register(static function (string $class): void {
	$file = __DIR__ . '/../vendor/nextcloud/ocp/' . str_replace('\\', '/', $class) . '.php';
	if (str_starts_with($class, 'OCP\\') && is_file($file)) {
		require_once $file;
	}
});
