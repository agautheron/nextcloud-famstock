<?php

declare(strict_types=1);

namespace OCA\FamStock\Tests\Unit\Service;

use OCA\FamStock\Db\Item;
use OCA\FamStock\Db\ItemMapper;
use OCA\FamStock\Db\TombstoneMapper;
use OCA\FamStock\Service\CategoryService;
use OCA\FamStock\Service\ConflictException;
use OCA\FamStock\Service\ItemService;
use OCA\FamStock\Service\LoanService;
use OCA\FamStock\Service\NotFoundException;
use OCA\FamStock\Service\PhotoService;
use OCA\FamStock\Service\ValidationException;
use OCA\FamStock\Tests\Unit\Helpers;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ItemServiceTest extends TestCase {
	use Helpers;

	private ItemMapper&MockObject $mapper;
	private TombstoneMapper&MockObject $tombstones;
	private PhotoService&MockObject $photos;
	private ItemService $service;

	protected function setUp(): void {
		$this->mapper = $this->createMock(ItemMapper::class);
		$this->tombstones = $this->createMock(TombstoneMapper::class);
		$this->photos = $this->createMock(PhotoService::class);
		$categories = $this->createMock(CategoryService::class);
		$categories->method('exists')->willReturnCallback(
			static fn (string $slug) => in_array($slug, ['shoes', 'bike', 'ski', 'ski_boots', 'rollers'], true),
		);
		$categories->method('fieldsOf')->willReturnCallback(static fn (string $slug) => $slug === 'bike' ? [
			['key' => 'frame', 'label' => 'Frame number', 'type' => 'text'],
			['key' => 'wheels', 'label' => 'Wheel size', 'type' => 'number'],
			['key' => 'serviced', 'label' => 'Last service', 'type' => 'date'],
			['key' => 'helmet', 'label' => 'Helmet included', 'type' => 'bool'],
			['key' => 'kind', 'label' => 'Kind', 'type' => 'choice', 'options' => ['Road', 'Mountain', 'Électrique']],
		] : []);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1764930000);
		$this->service = new ItemService($this->mapper, $this->tombstones, $categories, $this->photos, $time, $this->l10n(), new LoanService($this->l10n()));
	}

	private function existing(int $id, int $revision = 1): Item {
		$item = new Item();
		$item->setId($id);
		$item->setCategory('shoes');
		$item->setName('Bottes');
		$item->setBrand('Aigle');
		$item->setQuantity(1);
		$item->setRevision($revision);
		return $item;
	}

	public function testCreateNormalisesInput(): void {
		$this->mapper->expects($this->once())->method('insert')
			->willReturnCallback(static fn (Item $i) => $i);

		$item = $this->service->create([
			'category' => 'ski',
			'name' => '  Skis piste  ',
			'owner' => 'Léa',
			'quantity' => '2',
			'price' => '349,90',
			'purchaseDate' => '2025-12-24',
			'state' => 'new',
		], 'alice');

		$this->assertSame('ski', $item->getCategory());
		$this->assertSame('Skis piste', $item->getName());
		$this->assertSame(2, $item->getQuantity());
		$this->assertSame(349.9, $item->getPrice());
		$this->assertSame('2025-12-24', $item->getPurchaseDate());
		$this->assertSame('alice', $item->getCreatedBy());
		$this->assertSame(1764930000, $item->getCreatedAt());
		$this->assertFalse($item->getHasPhoto());
		$this->assertSame(1, $item->getRevision());
	}

	public function testCategoriesAddedByTheAdminAreAccepted(): void {
		$this->mapper->method('insert')->willReturnCallback(static fn (Item $i) => $i);
		$this->assertSame('rollers', $this->service->create(['category' => 'rollers', 'name' => 'Rollers'], 'alice')->getCategory());
	}

	public function testCreateAppliesDefaults(): void {
		$this->mapper->method('insert')->willReturnCallback(static fn (Item $i) => $i);
		$item = $this->service->create(['category' => 'bike', 'name' => 'VTT'], 'alice');
		$this->assertSame(1, $item->getQuantity());
		$this->assertSame('good', $item->getState());
		$this->assertNull($item->getPrice());
		$this->assertNull($item->getPurchaseDate());
		$this->assertSame('', $item->getOwner());
	}

	public static function invalidProvider(): array {
		return [
			'unknown category' => [['category' => 'boat', 'name' => 'x'], 'category'],
			'missing name' => [['category' => 'shoes', 'name' => '   '], 'name'],
			'name too long' => [['category' => 'shoes', 'name' => str_repeat('a', 201)], 'name'],
			'negative quantity' => [['category' => 'shoes', 'name' => 'x', 'quantity' => -1], 'quantity'],
			'decimal quantity' => [['category' => 'shoes', 'name' => 'x', 'quantity' => '1.5'], 'quantity'],
			'unknown state' => [['category' => 'shoes', 'name' => 'x', 'state' => 'broken'], 'state'],
			'bad date' => [['category' => 'shoes', 'name' => 'x', 'purchaseDate' => '2025-02-30'], 'purchaseDate'],
			'bad date format' => [['category' => 'shoes', 'name' => 'x', 'purchaseDate' => '24/12/2025'], 'purchaseDate'],
			'negative price' => [['category' => 'shoes', 'name' => 'x', 'price' => '-3'], 'price'],
			'text price' => [['category' => 'shoes', 'name' => 'x', 'price' => 'cher'], 'price'],
			'array field' => [['category' => 'shoes', 'name' => 'x', 'brand' => ['a']], 'brand'],
		];
	}

	/** @dataProvider invalidProvider */
	public function testCreateRejectsInvalidInput(array $data, string $field): void {
		$this->mapper->expects($this->never())->method('insert');
		try {
			$this->service->create($data, 'alice');
			$this->fail('ValidationException expected');
		} catch (ValidationException $e) {
			$this->assertArrayHasKey($field, $e->getErrors());
		}
	}

	public function testUpdateIsPartialAndBumpsRevision(): void {
		$this->mapper->method('find')->with(7)->willReturn($this->existing(7, 4));
		$this->mapper->expects($this->once())->method('update')->willReturnCallback(static fn (Item $i) => $i);

		$item = $this->service->update(7, ['quantity' => 3]);
		$this->assertSame(3, $item->getQuantity());
		$this->assertSame('Aigle', $item->getBrand());
		$this->assertSame('Bottes', $item->getName());
		$this->assertSame(5, $item->getRevision());
		$this->assertSame(1764930000, $item->getUpdatedAt());
	}

	public function testUpdateWithMatchingRevision(): void {
		$this->mapper->method('find')->willReturn($this->existing(7, 4));
		$this->mapper->method('update')->willReturnCallback(static fn (Item $i) => $i);
		$this->assertSame(5, $this->service->update(7, ['name' => 'x'], 4)->getRevision());
	}

	public function testUpdateWithStaleRevisionIsAConflict(): void {
		$this->mapper->method('find')->willReturn($this->existing(7, 4));
		$this->mapper->expects($this->never())->method('update');
		try {
			$this->service->update(7, ['name' => 'x'], 3);
			$this->fail('ConflictException expected');
		} catch (ConflictException $e) {
			$this->assertSame(4, $e->getCurrent()->getRevision());
			$this->assertSame('Bottes', $e->getCurrent()->getName());
		}
	}

	public function testDeleteWithStaleRevisionIsAConflict(): void {
		$this->mapper->method('find')->willReturn($this->existing(7, 2));
		$this->mapper->expects($this->never())->method('delete');
		$this->expectException(ConflictException::class);
		$this->service->delete(7, 1);
	}

	public function testUpdateUnknownItem(): void {
		$this->mapper->method('find')->willThrowException(new DoesNotExistException('nope'));
		$this->expectException(NotFoundException::class);
		$this->service->update(42, ['name' => 'x']);
	}

	public function testDeleteRemovesPhotoAndLeavesTombstone(): void {
		$existing = $this->existing(3);
		$this->mapper->method('find')->willReturn($existing);
		$this->photos->expects($this->once())->method('delete')->with(3);
		$this->tombstones->expects($this->once())->method('add')->with(3, 1764930000);
		$this->mapper->expects($this->once())->method('delete')->with($existing)->willReturn($existing);
		$this->service->delete(3);
	}

	public function testChangesSinceReturnsUpdatesAndDeletions(): void {
		$changed = [$this->existing(1)];
		$this->mapper->expects($this->once())->method('findUpdatedSince')->with(1700000000)->willReturn($changed);
		$this->tombstones->method('findSince')->with(1700000000)->willReturn([4, 9]);

		$changes = $this->service->changesSince(1700000000);
		$this->assertSame($changed, $changes['items']);
		$this->assertSame([4, 9], $changes['deleted']);
		$this->assertSame(1764930000, $changes['serverTime']);
		$this->assertFalse($changes['full']);
	}

	public function testChangesWithoutSinceIsAFullSync(): void {
		$this->mapper->expects($this->once())->method('findAll')->willReturn([]);
		$this->tombstones->expects($this->never())->method('findSince');
		$changes = $this->service->changesSince(null);
		$this->assertTrue($changes['full']);
		$this->assertSame([], $changes['deleted']);
	}

	public function testSetPhotoFlagsItem(): void {
		$existing = $this->existing(5);
		$this->mapper->method('find')->willReturn($existing);
		$this->mapper->method('update')->willReturnCallback(static fn (Item $i) => $i);
		$this->photos->expects($this->once())->method('store')->with(5, 'data');
		$item = $this->service->setPhoto(5, 'data');
		$this->assertTrue($item->getHasPhoto());
		$this->assertSame(2, $item->getRevision());
	}

	public function testFindAllRejectsUnknownCategory(): void {
		$this->expectException(ValidationException::class);
		$this->service->findAll('boat');
	}

	public function testFindAllWithoutFilter(): void {
		$this->mapper->expects($this->once())->method('findAll')->with(null)->willReturn([]);
		$this->assertSame([], $this->service->findAll(''));
	}

	public function testExtraValuesAreNormalisedByType(): void {
		$this->assertSame(
			['frame' => 'WTU 123', 'wheels' => '27.5', 'serviced' => '2026-03-01', 'helmet' => '1', 'other' => 'kept'],
			$this->service->validateExtra([
				'frame' => ' WTU 123 ', 'wheels' => '27,5', 'serviced' => '2026-03-01', 'helmet' => true,
				'other' => 'kept', 'empty' => '', 'Bad Key!' => 'dropped',
			], 'bike'),
		);
		$this->assertSame([], $this->service->validateExtra(['helmet' => false], 'bike'));
		$this->assertSame([], $this->service->validateExtra(null, 'bike'));
	}

	public function testInvalidExtraValuesAreReportedPerField(): void {
		try {
			$this->service->validateExtra(['wheels' => 'big', 'serviced' => '2026-02-30', 'frame' => ['x']], 'bike');
			$this->fail('expected a validation error');
		} catch (ValidationException $e) {
			$this->assertSame(['extra.wheels', 'extra.serviced', 'extra.frame'], array_keys($e->getErrors()));
		}
	}

	public function testCreateStoresExtraAndLoans(): void {
		$this->mapper->method('insert')->willReturnArgument(0);
		$item = $this->service->create([
			'category' => 'bike', 'name' => 'VTT', 'extra' => ['wheels' => '29'],
			'loans' => [['direction' => 'lent', 'person' => 'Paul', 'start' => '2026-11-01', 'due' => '2026-11-15']],
		], 'alice');
		$this->assertSame(['wheels' => '29'], $item->getExtraMap());
		$loan = $item->getActiveLoan();
		$this->assertNotNull($loan);
		$this->assertSame('Paul', $loan['person']);
		$this->assertSame('alice', $loan['by']);
		$json = json_decode((string)json_encode($item), true);
		$this->assertSame('29', $json['extra']['wheels']);
		$this->assertCount(1, $json['loans']);
	}

	public function testUpdateKeepsTheAuthorOfALoan(): void {
		$item = $this->existing(5);
		$item->setLoanList([['id' => 'abc', 'direction' => 'lent', 'person' => 'Paul', 'contact' => '', 'notes' => '',
			'start' => '2026-11-01', 'due' => null, 'returned' => null, 'by' => 'alice']]);
		$this->mapper->method('find')->willReturn($item);
		$this->mapper->method('update')->willReturnArgument(0);
		$updated = $this->service->update(5, ['loans' => [['id' => 'abc', 'direction' => 'lent', 'person' => 'Paul',
			'start' => '2026-11-01', 'returned' => '2026-11-20', 'by' => 'mallory']]], 1, 'bob');
		$this->assertSame('alice', $updated->getLoanList()[0]['by']);
		$this->assertNull($updated->getActiveLoan());
	}

	public function testChoiceTakesOneOfTheOptions(): void {
		$this->assertSame(['kind' => 'Mountain'], $this->service->validateExtra(['kind' => 'mountain '], 'bike'));
		$this->assertSame(['kind' => 'Électrique'], $this->service->validateExtra(['kind' => 'electrique'], 'bike'));
		$this->assertSame([], $this->service->validateExtra(['kind' => ''], 'bike'));
		try {
			$this->service->validateExtra(['kind' => 'Gravel'], 'bike');
			$this->fail('ValidationException expected');
		} catch (ValidationException $e) {
			$this->assertSame('Choose one of: Road, Mountain, Électrique.', $e->getErrors()['extra.kind']);
		}
	}

	public function testChoiceKeepsAValueWhoseOptionWasRemoved(): void {
		$this->assertSame(['kind' => 'Gravel'], $this->service->validateExtra(['kind' => 'Gravel'], 'bike', ['kind' => 'Gravel']));
	}

	public function testMatchOption(): void {
		$this->assertSame('Mi-saison', ItemService::matchOption('mi saison', ['Été', 'Mi-saison']));
		$this->assertSame('Été', ItemService::matchOption('ETE', ['Été', 'Mi-saison']));
		$this->assertNull(ItemService::matchOption('Automne', ['Été', 'Mi-saison']));
	}
}
