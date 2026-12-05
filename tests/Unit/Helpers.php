<?php

declare(strict_types=1);

namespace OCA\FamStock\Tests\Unit;

use OCP\IL10N;
use PHPUnit\Framework\TestCase;

trait Helpers {
	/** IL10N double that returns the English text with placeholders filled in. */
	protected function l10n(): IL10N {
		/** @var TestCase $this */
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(static fn (string $text, $params = []) => vsprintf($text, (array)$params));
		$l->method('n')->willReturnCallback(static fn (string $one, string $many, int $count) => str_replace('%n', (string)$count, $count === 1 ? $one : $many));
		return $l;
	}
}
