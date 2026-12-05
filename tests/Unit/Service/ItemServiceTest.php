<?php

declare(strict_types=1);

namespace OCA\FamStock\Tests\Unit\Service;

use OCA\FamStock\Db\Item;
use OCA\FamStock\Db\ItemMapper;
use OCA\FamStock\Service\ItemService;
use OCA\FamStock\Service\NotFoundException;
use OCA\FamStock\Service\PhotoService;
use OCA\FamStock\Service\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ItemServiceTest extends TestCase {
	private ItemMapper&MockObject $mapper;
	private PhotoService&MockObject $photos;
	private ItemService $service;

	protected function setUp(): void {
		$this->mapper = $this->createMock(ItemMapper::class);
		$this->photos = $this->createMock(PhotoService::class);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1764930000);
		$this->service = new ItemService($this->mapper, $this->photos, $time);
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

	public function testUpdateIsPartial(): void {
		$existing = new Item();
		$existing->setId(7);
		$existing->setCategory('shoes');
		$existing->setName('Bottes');
		$existing->setBrand('Aigle');
		$existing->setQuantity(1);

		$this->mapper->method('find')->with(7)->willReturn($existing);
		$this->mapper->expects($this->once())->method('update')->willReturnCallback(static fn (Item $i) => $i);

		$item = $this->service->update(7, ['quantity' => 3]);
		$this->assertSame(3, $item->getQuantity());
		$this->assertSame('Aigle', $item->getBrand());
		$this->assertSame('Bottes', $item->getName());
	}

	public function testUpdateUnknownItem(): void {
		$this->mapper->method('find')->willThrowException(new DoesNotExistException('nope'));
		$this->expectException(NotFoundException::class);
		$this->service->update(42, ['name' => 'x']);
	}

	public function testDeleteRemovesPhoto(): void {
		$existing = new Item();
		$existing->setId(3);
		$this->mapper->method('find')->willReturn($existing);
		$this->photos->expects($this->once())->method('delete')->with(3);
		$this->mapper->expects($this->once())->method('delete')->with($existing)->willReturn($existing);
		$this->service->delete(3);
	}

	public function testSetPhotoFlagsItem(): void {
		$existing = new Item();
		$existing->setId(5);
		$this->mapper->method('find')->willReturn($existing);
		$this->mapper->method('update')->willReturnCallback(static fn (Item $i) => $i);
		$this->photos->expects($this->once())->method('store')->with(5, 'data');
		$this->assertTrue($this->service->setPhoto(5, 'data')->getHasPhoto());
	}

	public function testFindAllRejectsUnknownCategory(): void {
		$this->expectException(ValidationException::class);
		$this->service->findAll('boat');
	}

	public function testFindAllWithoutFilter(): void {
		$this->mapper->expects($this->once())->method('findAll')->with(null)->willReturn([]);
		$this->assertSame([], $this->service->findAll(''));
	}
}
