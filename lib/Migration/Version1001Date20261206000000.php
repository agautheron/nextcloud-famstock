<?php

declare(strict_types=1);

namespace OCA\FamStock\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * 1.1: categories managed by the admin, item revisions and deletion
 * tombstones for offline sync. Default categories: see SeedCategories.
 */
class Version1001Date20261206000000 extends SimpleMigrationStep {
	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 */
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('famstock_categories')) {
			$table = $schema->createTable('famstock_categories');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('slug', Types::STRING, ['notnull' => true, 'length' => 32]);
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 100]);
			$table->addColumn('icon', Types::STRING, ['notnull' => false, 'length' => 16, 'default' => '']);
			$table->addColumn('size_label', Types::STRING, ['notnull' => false, 'length' => 100, 'default' => '']);
			$table->addColumn('size_hint', Types::STRING, ['notnull' => false, 'length' => 100, 'default' => '']);
			$table->addColumn('sort_order', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['slug'], 'famstock_cat_slug');
		}

		if (!$schema->hasTable('famstock_tombstones')) {
			$table = $schema->createTable('famstock_tombstones');
			$table->addColumn('item_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('deleted_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
			$table->setPrimaryKey(['item_id']);
			$table->addIndex(['deleted_at'], 'famstock_tomb_at');
		}

		$items = $schema->getTable('famstock_items');
		if (!$items->hasColumn('revision')) {
			$items->addColumn('revision', Types::INTEGER, ['notnull' => true, 'default' => 1, 'unsigned' => true]);
		}
		if (!$items->hasIndex('famstock_items_upd')) {
			$items->addIndex(['updated_at'], 'famstock_items_upd');
		}

		return $schema;
	}
}
