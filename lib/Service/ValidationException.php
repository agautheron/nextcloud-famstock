<?php

declare(strict_types=1);

namespace OCA\FamStock\Service;

class ValidationException extends \Exception {
	/** @param array<string,string> $errors field => message */
	public function __construct(
		private array $errors,
	) {
		parent::__construct(implode(' ', $errors));
	}

	/** @return array<string,string> */
	public function getErrors(): array {
		return $this->errors;
	}
}
