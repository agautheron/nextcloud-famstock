<?php

declare(strict_types=1);

namespace OCA\FamStock\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * 1.2: extra fields per category, their values on items, loans.
 * Stored as JSON so they travel with the item (offline sync, revisions).
 */
class Version1002Date20261208000000 extends SimpleMigrationStep {
	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 */
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$items = $schema->getTable('famstock_items');
		if (!$items->hasColumn('extra')) {
			$items->addColumn('extra', Types::TEXT, ['notnull' => false]);
		}
		if (!$items->hasColumn('loans')) {
			$items->addColumn('loans', Types::TEXT, ['notnull' => false]);
		}

		$categories = $schema->getTable('famstock_categories');
		if (!$categories->hasColumn('field_defs')) {
			$categories->addColumn('field_defs', Types::TEXT, ['notnull' => false]);
		}

		return $schema;
	}
}
