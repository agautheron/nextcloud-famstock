<?php

declare(strict_types=1);

namespace OCA\FamStock\Tests\Unit\Service;

use OCA\FamStock\Db\Category;
use OCA\FamStock\Db\Item;
use OCA\FamStock\Service\CategoryService;
use OCA\FamStock\Service\ImportService;
use OCA\FamStock\Service\ItemService;
use OCA\FamStock\Service\ValidationException;
use OCA\FamStock\Tests\Unit\Helpers;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ImportServiceTest extends TestCase {
	use Helpers;

	private ItemService&MockObject $items;
	private ImportService $service;
	/** @var Category[] */
	private array $categories;

	protected function setUp(): void {
		$shoes = $this->category('shoes', 'Chaussures', [
			['key' => 'type', 'label' => 'Type', 'type' => 'choice', 'options' => ['Sport', 'Ville', 'Randonnée', 'Plage']],
			['key' => 'season', 'label' => 'Saison', 'type' => 'choice', 'options' => ['Été', 'Hiver', 'Mi-saison', 'Toutes saisons']],
			['key' => 'waterproof', 'label' => 'Imperméable', 'type' => 'bool'],
		]);
		$bike = $this->category('bike', 'Vélos', [
			['key' => 'serviced', 'label' => 'Last service', 'type' => 'date'],
			['key' => 'type', 'label' => 'Type', 'type' => 'text'],
		]);
		$this->categories = [$shoes, $bike, $this->category('ski_boots', 'Chaussures de ski', []), $this->category('other', 'Autre', [])];
		$categories = $this->createMock(CategoryService::class);
		$categories->method('findAll')->willReturnCallback(fn () => $this->categories);
		$this->items = $this->createMock(ItemService::class);
		$this->service = new ImportService($categories, $this->items, $this->l10n());
	}

	private function category(string $slug, string $name, array $fields): Category {
		$category = new Category();
		$category->setSlug($slug);
		$category->setName($name);
		$category->setFieldList($fields);
		return $category;
	}

	public function testMappingOfTheExportHeadersInFrenchAndEnglish(): void {
		$this->assertSame(
			['category', 'name', 'brand', 'owner', 'size', 'quantity', 'location', 'state', 'purchaseDate', 'price', 'notes', '', 'extraText'],
			$this->service->suggestMapping(['Catégorie', 'Nom', 'Marque', 'Propriétaire', 'Taille', 'Quantité', 'Emplacement', 'État',
				'Date d\'achat', 'Prix', 'Notes', 'Prêt', 'Autres informations']),
		);
		$this->assertSame(
			['name', 'owner', 'field:saison', '', 'category', ''],
			$this->service->suggestMapping(['Name / model', ' OWNER ', 'Saison', 'Colour', 'Category', 'Category']),
		);
	}

	public function testTargetsListTheFieldsOfAllCategories(): void {
		$ids = array_column($this->service->targets(), 'label', 'id');
		$this->assertSame('Category', $ids['category']);
		$this->assertSame('Type (Chaussures, Vélos)', $ids['field:type']);
		$this->assertSame('Saison (Chaussures)', $ids['field:saison']);
	}

	public function testRowIsConverted(): void {
		$mapping = ['category', 'name', 'quantity', 'state', 'purchaseDate', 'price', 'field:saison', 'extraText'];
		[$data, $errors, $warnings] = $this->service->rowData(
			['chaussures', 'Baskets', '2', 'Neuf', '06/12/2025', '1 234,50 €', 'ete', 'Type: sport | Imperméable: oui | Unknown: x'],
			$mapping,
			$this->categories,
		);
		$this->assertSame([], $errors);
		$this->assertSame([], $warnings);
		$this->assertSame('shoes', $data['category']);
		$this->assertSame(2, $data['quantity']);
		$this->assertSame('new', $data['state']);
		$this->assertSame('2025-12-06', $data['purchaseDate']);
		$this->assertSame(1234.5, $data['price']);
		$this->assertSame(['type' => 'Sport', 'season' => 'Été', 'waterproof' => '1'], $data['extra']);
	}

	public function testDefaultsAndUnknownCategory(): void {
		[$data, $errors, $warnings] = $this->service->rowData(['Rollers', 'Patins'], ['category', 'name'], $this->categories);
		$this->assertSame('other', $data['category']);
		$this->assertSame(1, $data['quantity']);
		$this->assertSame('good', $data['state']);
		$this->assertNull($data['purchaseDate']);
		$this->assertNull($data['price']);
		$this->assertSame([], $errors);
		$this->assertSame(['Unknown category "Rollers": the item goes to "Autre".'], $warnings);

		[$data, , $warnings] = $this->service->rowData(['', 'Patins'], ['category', 'name'], $this->categories);
		$this->assertSame('other', $data['category']);
		$this->assertSame([], $warnings);

		[$data] = $this->service->rowData(['ski boots', 'Patins'], ['category', 'name'], $this->categories);
		$this->assertSame('ski_boots', $data['category']);
	}

	public function testUnknownConditionIsAnError(): void {
		[, $errors] = $this->service->rowData(['X', 'cassé'], ['name', 'state'], $this->categories);
		$this->assertArrayHasKey('state', $errors);
	}

	public function testDryRunChecksWithoutSaving(): void {
		$this->items->expects($this->never())->method('create');
		$this->items->method('validate')->willReturnCallback(static function (array $data) {
			if ($data['name'] === '') {
				throw new ValidationException(['name' => 'The name is required.']);
			}
			return $data;
		});
		$result = $this->service->import([['A'], ['', 'x'], [''], ['C']], ['name', 'notes'], 'emma', true);
		$this->assertSame(0, $result['created']);
		$this->assertSame(1, $result['skipped']);
		$this->assertSame([2, 3, 5], array_column($result['rows'], 'line'));
		$this->assertSame(['name' => 'The name is required.'], $result['rows'][1]['errors']);
	}

	public function testImportCreatesOnlyValidRows(): void {
		$this->items->expects($this->exactly(2))->method('create')->willReturnCallback(static function (array $data, string $user) {
			if ($data['name'] === 'bad') {
				throw new ValidationException(['price' => 'Invalid price.']);
			}
			return new Item();
		});
		$result = $this->service->import([['A'], ['bad'], ['B', 'cassé']], ['name', 'state'], 'emma', false);
		$this->assertSame(1, $result['created']);
		$this->assertSame(2, $result['skipped']);
	}

	public function testNameColumnIsRequired(): void {
		$this->expectException(ValidationException::class);
		$this->service->import([['A']], ['brand'], 'emma', true);
	}

	public static function dateProvider(): array {
		return [
			['2025-12-06', '2025-12-06'],
			['2025-12-06T10:00:00', '2025-12-06'],
			['6/12/2025', '2025-12-06'],
			['06.12.25', '2025-12-06'],
			['12/31/2025', '2025-12-31'],
			['45266', '2023-12-06'],
			['31/02/2025', null],
			['last year', null],
		];
	}

	/** @dataProvider dateProvider */
	public function testParseDate(string $input, ?string $expected): void {
		$this->assertSame($expected, ImportService::parseDate($input));
	}

	public static function priceProvider(): array {
		return [
			['12', 12.0],
			['12,5', 12.5],
			['1 234,50 €', 1234.5],
			['$1,234.50', 1234.5],
			['1.234,50', 1234.5],
			['1,234,567', 1234567.0],
			['free', null],
		];
	}

	/** @dataProvider priceProvider */
	public function testParsePrice(string $input, ?float $expected): void {
		$this->assertSame($expected, ImportService::parsePrice($input));
	}
}
