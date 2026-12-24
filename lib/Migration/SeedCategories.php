<?php

declare(strict_types=1);

namespace OCA\FamStock\Migration;

use OCA\FamStock\Service\DefaultCategories;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Creates the default categories on install and on upgrade from 1.0,
 * and adds the defaults of later versions (« Other », shoe types, books).
 * (Migration post-steps are skipped on fresh installs, repair steps are not.)
 */
class SeedCategories implements IRepairStep {
	public function __construct(
		private DefaultCategories $defaults,
	) {
	}

	public function getName(): string {
		return 'Create the default Stock categories';
	}

	public function run(IOutput $output): void {
		$created = $this->defaults->seedOnce();
		if ($created > 0) {
			$output->info("Created $created default categories");
		}
		foreach ($this->defaults->upgradeOnce() as $added) {
			$output->info("Added default: $added");
		}
	}
}
