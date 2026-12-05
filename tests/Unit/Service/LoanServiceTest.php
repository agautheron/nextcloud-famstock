<?php

declare(strict_types=1);

namespace OCA\FamStock\Tests\Unit\Service;

use OCA\FamStock\Service\LoanService;
use OCA\FamStock\Service\ValidationException;
use OCA\FamStock\Tests\Unit\Helpers;
use PHPUnit\Framework\TestCase;

class LoanServiceTest extends TestCase {
	use Helpers;

	private LoanService $service;

	protected function setUp(): void {
		$this->service = new LoanService($this->l10n());
	}

	private function loan(array $data = []): array {
		return array_merge(['direction' => 'lent', 'person' => 'Paul', 'start' => '2026-11-01'], $data);
	}

	public function testValidLoanIsCleaned(): void {
		$loans = $this->service->validate([$this->loan(['id' => 'l1', 'person' => ' Paul ', 'due' => '2026-11-15', 'extra' => 'x'])], [], 'alice');
		$this->assertSame([
			'id' => 'l1', 'direction' => 'lent', 'person' => 'Paul', 'contact' => '', 'notes' => '',
			'start' => '2026-11-01', 'due' => '2026-11-15', 'returned' => null, 'by' => 'alice',
		], $loans[0]);
		$this->assertCount(1, $loans);
	}

	public function testEmptyInputMeansNoLoans(): void {
		$this->assertSame([], $this->service->validate(null, [], 'alice'));
		$this->assertSame([], $this->service->validate([], [], 'alice'));
	}

	public function testMissingOrDuplicateIdsAreGenerated(): void {
		$loans = $this->service->validate([
			$this->loan(['id' => 'bad id!', 'returned' => '2026-11-02']),
			$this->loan(['id' => 'same', 'returned' => '2026-11-03']),
			$this->loan(['id' => 'same']),
		], [], 'alice');
		$ids = array_column($loans, 'id');
		$this->assertCount(3, array_unique($ids));
		$this->assertNotSame('bad id!', $ids[0]);
		$this->assertSame('same', $ids[1]);
	}

	public static function invalidProvider(): array {
		return [
			'not a list' => [['person' => 'Paul']],
			'unknown direction' => [[['direction' => 'stolen', 'person' => 'Paul', 'start' => '2026-11-01']]],
			'no person' => [[['direction' => 'borrowed', 'person' => ' ', 'start' => '2026-11-01']]],
			'bad start' => [[['person' => 'Paul', 'start' => '2026-13-01']]],
			'due before start' => [[['person' => 'Paul', 'start' => '2026-11-01', 'due' => '2026-10-01']]],
			'returned before start' => [[['person' => 'Paul', 'start' => '2026-11-01', 'returned' => '2026-10-01']]],
			'person too long' => [[['person' => str_repeat('a', 101), 'start' => '2026-11-01']]],
			'two active loans' => [[['person' => 'Paul', 'start' => '2026-11-01'], ['person' => 'Léa', 'start' => '2026-11-02']]],
		];
	}

	/** @dataProvider invalidProvider */
	public function testInvalidLoansAreRejected(mixed $input): void {
		try {
			$this->service->validate($input, [], 'alice');
			$this->fail('expected a validation error');
		} catch (ValidationException $e) {
			$this->assertArrayHasKey('loans', $e->getErrors());
		}
	}

	public function testAuthorIsKeptFromTheStoredLoan(): void {
		$loans = $this->service->validate(
			[$this->loan(['id' => 'l1', 'by' => 'bob']), $this->loan(['id' => 'l0', 'returned' => '2026-11-01'])],
			[['id' => 'l1', 'by' => 'alice']],
			'carol',
		);
		$this->assertSame('alice', $loans[0]['by']);
		$this->assertSame('carol', $loans[1]['by']);
	}

	public function testOverdue(): void {
		$this->assertTrue(LoanService::isOverdue(['due' => '2026-11-01', 'returned' => null], '2026-11-02'));
		$this->assertFalse(LoanService::isOverdue(['due' => '2026-11-02', 'returned' => null], '2026-11-02'));
		$this->assertFalse(LoanService::isOverdue(['due' => '2026-11-01', 'returned' => '2026-11-01'], '2026-11-05'));
		$this->assertFalse(LoanService::isOverdue(['due' => null, 'returned' => null], '2026-11-05'));
		$this->assertFalse(LoanService::isOverdue(null, '2026-11-05'));
	}
}
