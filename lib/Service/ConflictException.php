<?php

declare(strict_types=1);

namespace OCA\FamStock\Service;

use OCA\FamStock\Db\Item;

/**
 * The item was modified by someone else since the client loaded it.
 */
class ConflictException extends \Exception {
	public function __construct(
		private Item $current,
		string $message,
	) {
		parent::__construct($message);
	}

	public function getCurrent(): Item {
		return $this->current;
	}
}
