<?php

declare(strict_types=1);

namespace OCA\FamStock\Tests\Unit\BackgroundJob;

use OCA\FamStock\BackgroundJob\OverdueLoans;
use OCA\FamStock\Db\Item;
use OCA\FamStock\Db\ItemMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IUserManager;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class OverdueLoansTest extends TestCase {
	private IManager&MockObject $manager;
	private OverdueLoans $job;
	/** @var Item[] */
	private array $items = [];
	private string $state = '{}';
	/** @var list<array<string,mixed>> */
	private array $sent = [];
	/** @var list<string> */
	private array $processed = [];

	protected function setUp(): void {
		$mapper = $this->createMock(ItemMapper::class);
		$mapper->method('findAll')->willReturnCallback(fn () => $this->items);
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->willReturnCallback(fn () => $this->state);
		$config->method('setAppValue')->willReturnCallback(function ($app, $key, $value) {
			$this->state = $value;
		});
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturnCallback(static fn (string $uid) => $uid !== 'ghost');
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-12-05'));

		$this->manager = $this->createMock(IManager::class);
		$this->manager->method('createNotification')->willReturnCallback(fn () => $this->notification());
		$this->manager->method('notify')->willReturnCallback(function (INotification $n) {
			$this->sent[] = ['user' => $n->getUser(), 'object' => $n->getObjectId(), 'params' => $n->getSubjectParameters()];
		});
		$this->manager->method('markProcessed')->willReturnCallback(function (INotification $n) {
			$this->processed[] = $n->getObjectId();
		});
		$this->job = new OverdueLoans($time, $mapper, $this->manager, $config, $users);
	}

	/** Minimal in-memory notification (the real class lives in the server). */
	private function notification(): INotification {
		$data = [];
		$n = $this->createMock(INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject', 'setSubject'] as $method) {
			$n->method($method)->willReturnCallback(function (...$args) use (&$data, $method, $n) {
				$data[$method] = $args;
				return $n;
			});
		}
		$n->method('getUser')->willReturnCallback(function () use (&$data) {
			return $data['setUser'][0] ?? '';
		});
		$n->method('getObjectId')->willReturnCallback(function () use (&$data) {
			return $data['setObject'][1] ?? '';
		});
		$n->method('getSubjectParameters')->willReturnCallback(function () use (&$data) {
			return $data['setSubject'][1] ?? [];
		});
		return $n;
	}

	private function item(int $id, ?array $loan, string $createdBy = 'alice'): Item {
		$item = new Item();
		$item->setId($id);
		$item->setName('Item ' . $id);
		$item->setCreatedBy($createdBy);
		$item->setLoanList($loan === null ? [] : [array_merge([
			'id' => 'loan' . $id, 'direction' => 'lent', 'person' => 'Paul', 'contact' => '', 'notes' => '',
			'start' => '2026-11-01', 'due' => '2026-12-01', 'returned' => null, 'by' => 'bob',
		], $loan)]);
		return $item;
	}

	public function testOverdueLoansAreNotifiedOnce(): void {
		$this->items = [
			$this->item(1, []),
			$this->item(2, ['due' => '2026-12-10']),
			$this->item(3, ['returned' => '2026-12-02']),
			$this->item(4, null),
			$this->item(5, ['by' => '', 'direction' => 'borrowed']),
			$this->item(6, ['by' => 'ghost']),
		];
		$this->assertSame(2, $this->job->check('2026-12-05'));
		$this->assertSame([['user' => 'bob', 'object' => '1'], ['user' => 'alice', 'object' => '5']],
			array_map(static fn ($s) => ['user' => $s['user'], 'object' => $s['object']], $this->sent));
		$this->assertSame('borrowed', $this->sent[1]['params']['direction']);

		$this->assertSame(0, $this->job->check('2026-12-06'), 'no second notification');
		$this->assertSame([], $this->processed);
	}

	public function testReturnedLoanClearsItsNotification(): void {
		$this->items = [$this->item(1, [])];
		$this->job->check('2026-12-05');
		$this->items = [$this->item(1, ['returned' => '2026-12-05'])];
		$this->assertSame(0, $this->job->check('2026-12-06'));
		$this->assertSame(['1'], $this->processed);
		$this->assertSame('{}', $this->state);
	}

	public function testExtendedLoanIsNotifiedAgainWhenOverdueAgain(): void {
		$this->items = [$this->item(1, [])];
		$this->job->check('2026-12-05');
		$this->items = [$this->item(1, ['due' => '2026-12-08'])];
		$this->job->check('2026-12-06');
		$this->assertSame(['1'], $this->processed);
		$this->assertSame(1, $this->job->check('2026-12-09'));
	}
}
