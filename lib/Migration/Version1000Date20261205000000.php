<?php

declare(strict_types=1);

namespace OCA\FamStock\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version1000Date20261205000000 extends SimpleMigrationStep {
	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 */
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('famstock_items')) {
			return null;
		}

		$table = $schema->createTable('famstock_items');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('category', Types::STRING, ['notnull' => true, 'length' => 32]);
		$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 200]);
		$table->addColumn('brand', Types::STRING, ['notnull' => false, 'length' => 100, 'default' => '']);
		$table->addColumn('owner', Types::STRING, ['notnull' => false, 'length' => 100, 'default' => '']);
		$table->addColumn('size', Types::STRING, ['notnull' => false, 'length' => 50, 'default' => '']);
		$table->addColumn('quantity', Types::INTEGER, ['notnull' => true, 'default' => 1, 'unsigned' => true]);
		$table->addColumn('location', Types::STRING, ['notnull' => false, 'length' => 100, 'default' => '']);
		$table->addColumn('state', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'good']);
		$table->addColumn('purchase_date', Types::STRING, ['notnull' => false, 'length' => 10]);
		$table->addColumn('price', Types::FLOAT, ['notnull' => false]);
		$table->addColumn('notes', Types::TEXT, ['notnull' => false]);
		$table->addColumn('has_photo', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
		$table->addColumn('created_by', Types::STRING, ['notnull' => false, 'length' => 64, 'default' => '']);
		$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0, 'unsigned' => true]);
		$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0, 'unsigned' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['category'], 'famstock_items_cat');

		return $schema;
	}
}
