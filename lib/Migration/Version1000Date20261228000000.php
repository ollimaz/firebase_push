<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Olli
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FirebasePush\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version1000Date20261228000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('firebase_push_devices')) {
			return null;
		}

		$table = $schema->createTable('firebase_push_devices');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('installation_id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('registration_id', Types::STRING, ['notnull' => true, 'length' => 32]);
		$table->addColumn('token', Types::TEXT, ['notnull' => true]);
		$table->addColumn('token_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('platform', Types::STRING, ['notnull' => true, 'length' => 16]);
		$table->addColumn('name', Types::STRING, ['notnull' => false, 'length' => 64]);
		$table->addColumn('auth_token_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->setPrimaryKey(['id'], 'fbpush_dev_pk');
		$table->addUniqueIndex(['user_id', 'installation_id'], 'fbpush_dev_user_inst');
		$table->addUniqueIndex(['token_hash'], 'fbpush_dev_token');
		$table->addIndex(['auth_token_id'], 'fbpush_dev_auth');
		return $schema;
	}
}
