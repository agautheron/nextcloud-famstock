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
}
