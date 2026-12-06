<?php

declare(strict_types=1);

namespace OCA\FamStock\Tests\Unit\Service;

use OCA\FamStock\Db\Category;
use OCA\FamStock\Db\CategoryMapper;
use OCA\FamStock\Db\ItemMapper;
use OCA\FamStock\Service\CategoryService;
use OCA\FamStock\Service\ValidationException;
use OCA\FamStock\Tests\Unit\Helpers;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CategoryServiceTest extends TestCase {
	use Helpers;

	private CategoryMapper&MockObject $mapper;
	private ItemMapper&MockObject $items;
	private CategoryService $service;
	/** @var Category[] */
	private array $stored = [];

	protected function setUp(): void {
		$this->mapper = $this->createMock(CategoryMapper::class);
		$this->items = $this->createMock(ItemMapper::class);
		$this->stored = [$this->category(1, 'shoes', 'Chaussures', 1), $this->category(2, 'bike', 'Vélos', 2), $this->category(3, 'ski', 'Skis', 3)];
		$this->mapper->method('findAll')->willReturnCallback(fn () => $this->stored);
		$this->mapper->method('find')->willReturnCallback(function (int $id) {
			foreach ($this->stored as $c) {
				if ($c->getId() === $id) {
					return $c;
				}
			}
			throw new \OCP\AppFramework\Db\DoesNotExistException('no');
		});
		$this->service = new CategoryService($this->mapper, $this->items, $this->l10n());
	}

	private function category(int $id, string $slug, string $name, int $order): Category {
		$c = new Category();
		$c->setId($id);
		$c->setSlug($slug);
		$c->setName($name);
		$c->setSortOrder($order);
		return $c;
	}

	public static function slugProvider(): array {
		return [
			['Rollers & skates', 'rollers_skates'],
			['Chaussures de ski', 'chaussures_de_ski'],
			['Vélos', 'velos'],
			['  ', 'category'],
			['🛼', 'category'],
			[str_repeat('abc', 20), substr(str_repeat('abc', 20), 0, 24)],
		];
	}

	/** @dataProvider slugProvider */
	public function testSlugify(string $name, string $expected): void {
		$this->assertSame($expected, CategoryService::slugify($name));
	}

	public function testCreateAppendsWithUniqueSlug(): void {
		$this->stored[] = $this->category(4, 'rollers', 'Rollers', 4);
		$this->mapper->method('maxSortOrder')->willReturn(4);
		$this->mapper->expects($this->once())->method('insert')->willReturnCallback(static fn (Category $c) => $c);

		$created = $this->service->create(['name' => ' Rollers ', 'icon' => '🛼', 'sizeLabel' => 'Pointure']);
		$this->assertSame('rollers_2', $created->getSlug());
		$this->assertSame('Rollers', $created->getName());
		$this->assertSame(5, $created->getSortOrder());
		$this->assertSame('🛼', $created->getIcon());
	}

	public function testCreateRequiresAName(): void {
		$this->mapper->expects($this->never())->method('insert');
		try {
			$this->service->create(['name' => '']);
			$this->fail('ValidationException expected');
		} catch (ValidationException $e) {
			$this->assertArrayHasKey('name', $e->getErrors());
		}
	}

	public function testUpdateKeepsTheSlug(): void {
		$this->mapper->method('update')->willReturnCallback(static fn (Category $c) => $c);
		$updated = $this->service->update(2, ['name' => 'Bicyclettes']);
		$this->assertSame('Bicyclettes', $updated->getName());
		$this->assertSame('bike', $updated->getSlug());
	}

	public function testDeleteRefusedWhileItemsUseTheCategory(): void {
		$this->items->method('countByCategory')->with('bike')->willReturn(3);
		$this->mapper->expects($this->never())->method('delete');
		try {
			$this->service->delete(2);
			$this->fail('ValidationException expected');
		} catch (ValidationException $e) {
			$this->assertStringContainsString('3 items', $e->getErrors()['category']);
		}
	}

	public function testDeleteEmptyCategory(): void {
		$this->items->method('countByCategory')->willReturn(0);
		$this->mapper->expects($this->once())->method('delete')->willReturnArgument(0);
		$this->assertSame('ski', $this->service->delete(3)->getSlug());
	}

	public function testReorder(): void {
		$this->mapper->method('update')->willReturnCallback(static fn (Category $c) => $c);
		$this->service->reorder([3, 1]);
		$order = [];
		foreach ($this->stored as $c) {
			$order[$c->getSlug()] = $c->getSortOrder();
		}
		// listed ones first, the missing one keeps its place at the end
		$this->assertSame(['shoes' => 2, 'bike' => 3, 'ski' => 1], $order);
	}

	public function testExists(): void {
		$this->assertTrue($this->service->exists('ski'));
		$this->assertFalse($this->service->exists('boat'));
	}

	public function testFieldsGetStableKeys(): void {
		$fields = $this->service->validateFields([
			['label' => 'Frame number', 'type' => 'text'],
			['label' => 'Wheel size', 'type' => 'number'],
			['label' => 'Frame number', 'type' => 'date'],
			['label' => '🛼', 'type' => 'bool'],
		]);
		$this->assertSame(['frame_number', 'wheel_size', 'frame_number_2', 'field'], array_column($fields, 'key'));
		$this->assertSame('number', $fields[1]['type']);
	}

	public function testExistingKeysAreKeptOnRename(): void {
		$current = [['key' => 'frame_number', 'label' => 'Frame number', 'type' => 'text']];
		$fields = $this->service->validateFields([
			['key' => 'invented', 'label' => 'Other', 'type' => 'text'],
			['key' => 'frame_number', 'label' => 'Serial number', 'type' => 'text'],
		], $current);
		$this->assertSame(['other', 'frame_number'], array_column($fields, 'key'));
		$this->assertSame('Serial number', $fields[1]['label']);
	}

	public function testRemovedFieldAddedBackGetsItsKey(): void {
		$current = [['key' => 'frame_number', 'label' => 'Frame number', 'type' => 'text']];
		$fields = $this->service->validateFields([['label' => 'Frame Number', 'type' => 'text']], $current);
		$this->assertSame('frame_number', $fields[0]['key']);
		$fields = $this->service->validateFields([['label' => 'Frame number!', 'type' => 'text'], ['key' => 'frame_number', 'label' => 'Old', 'type' => 'text']], $current);
		$this->assertSame(['frame_number_2', 'frame_number'], array_column($fields, 'key'));
	}

	public static function invalidFieldsProvider(): array {
		return [
			'not a list' => [['label' => 'x']],
			'no label' => [[['label' => ' ', 'type' => 'text']]],
			'unknown type' => [[['label' => 'x', 'type' => 'colour']]],
			'too many' => [array_fill(0, 31, ['label' => 'x', 'type' => 'text'])],
			'choice without options' => [[['label' => 'Type', 'type' => 'choice', 'options' => [' ']]]],
			'too many options' => [[['label' => 'Type', 'type' => 'choice', 'options' => range(1, 51)]]],
			'option too long' => [[['label' => 'Type', 'type' => 'choice', 'options' => [str_repeat('x', 101)]]]],
		];
	}

	/** @dataProvider invalidFieldsProvider */
	public function testInvalidFieldsAreRejected(mixed $input): void {
		$this->expectException(ValidationException::class);
		$this->service->validateFields($input);
	}

	public function testFieldsOfACategory(): void {
		$this->stored[1]->setFieldList([['key' => 'frame', 'label' => 'Frame', 'type' => 'text']]);
		$this->assertSame('frame', $this->service->fieldsOf('bike')[0]['key']);
		$this->assertSame([], $this->service->fieldsOf('ski'));
		$this->assertSame([], $this->service->fieldsOf('unknown'));
	}

	public function testCreateWithFields(): void {
		$this->mapper->method('insert')->willReturnArgument(0);
		$category = $this->service->create(['name' => 'Rollers', 'fields' => [['label' => 'Wheels', 'type' => 'number']]]);
		$this->assertSame([['key' => 'wheels', 'label' => 'Wheels', 'type' => 'number']], $category->getFieldList());
		$json = json_decode((string)json_encode($category), true);
		$this->assertSame('wheels', $json['fields'][0]['key']);
	}

	public function testChoiceOptionsAreCleaned(): void {
		$fields = $this->service->validateFields([
			['label' => 'Season', 'type' => 'choice', 'options' => [' Summer ', 'Winter', 'summer', '']],
			['label' => 'Type', 'type' => 'choice', 'options' => "Sport\nCity\r\nBeach"],
			['label' => 'Notes', 'type' => 'text', 'options' => ['ignored']],
		]);
		$this->assertSame(['Summer', 'Winter'], $fields[0]['options']);
		$this->assertSame(['Sport', 'City', 'Beach'], $fields[1]['options']);
		$this->assertArrayNotHasKey('options', $fields[2]);
	}

	public function testChoiceOptionsAreStored(): void {
		$category = $this->stored[0];
		$category->setFieldList([['key' => 'season', 'label' => 'Season', 'type' => 'choice', 'options' => ['Summer', 'Winter']]]);
		$json = json_decode((string)json_encode($category), true);
		$this->assertSame(['Summer', 'Winter'], $json['fields'][0]['options']);
		$this->assertFalse($json['protected']);
	}

	public function testOtherCannotBeDeleted(): void {
		$this->stored[] = $this->category(4, 'other', 'Autre', 4);
		$this->items->method('countByCategory')->willReturn(0);
		$this->mapper->expects($this->never())->method('delete');
		$this->assertTrue(json_decode((string)json_encode($this->stored[3]), true)['protected']);
		$this->expectException(ValidationException::class);
		$this->service->delete(4);
	}

	public function testOtherCanBeRenamed(): void {
		$this->stored[] = $this->category(4, 'other', 'Autre', 4);
		$this->mapper->method('update')->willReturnArgument(0);
		$category = $this->service->update(4, ['name' => 'Divers']);
		$this->assertSame('Divers', $category->getName());
		$this->assertSame('other', $category->getSlug());
	}
}
