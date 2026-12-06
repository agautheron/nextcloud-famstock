<?php

declare(strict_types=1);

namespace OCA\FamStock\Tests\Unit\Service;

use OCA\FamStock\Db\Category;
use OCA\FamStock\Db\CategoryMapper;
use OCA\FamStock\Service\DefaultCategories;
use OCA\FamStock\Tests\Unit\Helpers;
use OCP\IConfig;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

class DefaultCategoriesTest extends TestCase {
	use Helpers;

	/** @var Category[] */
	private array $stored = [];
	/** @var array<string,string> */
	private array $appValues = [];
	private DefaultCategories $defaults;

	protected function setUp(): void {
		$mapper = $this->createMock(CategoryMapper::class);
		$mapper->method('findAll')->willReturnCallback(fn () => $this->stored);
		$mapper->method('insert')->willReturnCallback(function (Category $c) {
			$this->stored[] = $c;
			return $c;
		});
		$mapper->method('update')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($this->l10n());
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('en');
		$config->method('getAppValue')->willReturnCallback(fn ($app, $key, $default) => $this->appValues[$key] ?? $default);
		$config->method('setAppValue')->willReturnCallback(function ($app, $key, $value) {
			$this->appValues[$key] = $value;
		});
		$this->defaults = new DefaultCategories($mapper, $factory, $config);
	}

	private function slugs(): array {
		return array_map(static fn (Category $c) => $c->getSlug(), $this->stored);
	}

	public function testFreshInstall(): void {
		$this->assertSame(5, $this->defaults->seedOnce());
		$this->assertSame([], $this->defaults->upgradeOnce());
		$this->assertSame(['shoes', 'bike', 'ski', 'ski_boots', 'other'], $this->slugs());
		$this->assertTrue($this->stored[4]->isProtected());
		$fields = $this->stored[0]->getFieldList();
		$this->assertSame(['type', 'season'], array_column($fields, 'key'));
		$this->assertSame(['Sport', 'City', 'Hiking', 'Beach'], $fields[0]['options']);
		$this->assertSame(['Summer', 'Winter', 'Mid-season', 'All seasons'], $fields[1]['options']);
	}

	public function testUpgradeAddsOtherAndShoeFieldsOnce(): void {
		$this->appValues['categories_seeded'] = 'yes';
		$shoes = new Category();
		$shoes->setSlug('shoes');
		$shoes->setSortOrder(3);
		$shoes->setFieldList([['key' => 'type', 'label' => 'Kind', 'type' => 'text']]);
		$this->stored = [$shoes];

		$this->assertSame(0, $this->defaults->seedOnce());
		$this->assertSame(['other', 'shoes fields'], $this->defaults->upgradeOnce());
		$this->assertSame(['shoes', 'other'], $this->slugs());
		$this->assertSame(4, $this->stored[1]->getSortOrder());
		// the admin's own "type" field is kept, only the season is added
		$this->assertSame(['Kind', 'Season'], array_column($shoes->getFieldList(), 'label'));

		$this->assertSame([], $this->defaults->upgradeOnce());
		$this->assertCount(2, $this->stored);
	}

	public function testUpgradeWithoutShoes(): void {
		$this->appValues['categories_seeded'] = 'yes';
		$other = new Category();
		$other->setSlug('other');
		$this->stored = [$other];
		$this->assertSame([], $this->defaults->upgradeOnce());
		$this->assertCount(1, $this->stored);
	}
}
