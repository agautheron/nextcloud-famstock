<?php

declare(strict_types=1);

namespace OCA\FamStock\Tests\Unit\Service;

use OCA\FamStock\Service\SpreadsheetReader;
use OCA\FamStock\Service\ValidationException;
use OCA\FamStock\Tests\Unit\Helpers;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class SpreadsheetReaderTest extends TestCase {
	use Helpers;

	private SpreadsheetReader $reader;
	/** @var string[] */
	private array $files = [];

	protected function setUp(): void {
		$this->reader = new SpreadsheetReader($this->l10n());
	}

	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}
	}

	private function file(string $content): string {
		$path = (string)tempnam(sys_get_temp_dir(), 'famstock');
		file_put_contents($path, $content);
		$this->files[] = $path;
		return $path;
	}

	/** @param array<string,string> $entries */
	private function zip(array $entries): string {
		$path = $this->file('');
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		foreach ($entries as $name => $content) {
			$zip->addFromString($name, $content);
		}
		$zip->close();
		return $path;
	}

	public function testCsvExportOfStock(): void {
		$csv = "\xEF\xBB\xBFCategory;Name;Notes\r\nShoes;Baskets;\"two\r\nlines; with ;\"\r\n\r\nBikes;VTT;\r\n";
		$this->assertSame([
			['Category', 'Name', 'Notes'],
			['Shoes', 'Baskets', "two\nlines; with ;"],
			['Bikes', 'VTT'],
		], $this->reader->read($this->file($csv), 'stock.csv'));
	}

	public function testCsvWithCommasAndWindowsEncoding(): void {
		$csv = mb_convert_encoding("Nom,Propriétaire,Prix\n\"Skis, rouges\",Zoé,\"12,50\"\n", 'Windows-1252', 'UTF-8');
		$this->assertSame([['Nom', 'Propriétaire', 'Prix'], ['Skis, rouges', 'Zoé', '12,50']], $this->reader->read($this->file($csv), 'x.csv'));
	}

	public function testCsvUtf16(): void {
		$csv = "\xFF\xFE" . mb_convert_encoding("Name\tSize\nBottes\t38\n", 'UTF-16LE', 'UTF-8');
		$this->assertSame([['Name', 'Size'], ['Bottes', '38']], $this->reader->read($this->file($csv), 'x.txt'));
	}

	public function testXlsx(): void {
		$ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
		$rel = 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
		$path = $this->zip([
			'[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
			'xl/workbook.xml' => "<?xml version=\"1.0\"?><workbook $ns $rel><sheets><sheet name=\"Stock\" sheetId=\"1\" r:id=\"rId7\"/></sheets></workbook>",
			'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
				. '<Relationship Id="rId7" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/data.xml"/></Relationships>',
			'xl/sharedStrings.xml' => "<?xml version=\"1.0\"?><sst $ns><si><t>Name</t></si><si><t>Purchase date</t></si><si><r><t>Chaus</t></r><r><t>sures</t></r></si></sst>",
			'xl/styles.xml' => "<?xml version=\"1.0\"?><styleSheet $ns><numFmts><numFmt numFmtId=\"164\" formatCode=\"dd/mm/yyyy\"/><numFmt numFmtId=\"165\" formatCode=\"0.00 &quot;€&quot;\"/></numFmts>"
				. '<cellXfs><xf numFmtId="0"/><xf numFmtId="164"/><xf numFmtId="165"/><xf numFmtId="14"/></cellXfs></styleSheet>',
			'xl/worksheets/data.xml' => "<?xml version=\"1.0\"?><worksheet $ns><sheetData>"
				. '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="D1" t="inlineStr"><is><t>Price</t></is></c></row>'
				. '<row r="2"><c r="A2" t="s"><v>2</v></c><c r="B2" s="1"><v>45266</v></c><c r="D2" s="2"><v>12.5</v></c></row>'
				. '<row r="4"><c r="A4" t="str"><v>Vélo</v></c><c r="B4" s="3"><v>45000.75</v></c><c r="C4" t="b"><v>1</v></c></row>'
				. '</sheetData></worksheet>',
		]);
		$this->assertSame([
			['Name', 'Purchase date', '', 'Price'],
			['Chaussures', '2023-12-06', '', '12.5'],
			['Vélo', '2023-03-15', 'TRUE'],
		], $this->reader->read($path, 'stock.xlsx'));
	}

	public function testOds(): void {
		$ns = 'xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"';
		$path = $this->zip([
			'mimetype' => 'application/vnd.oasis.opendocument.spreadsheet',
			'content.xml' => "<?xml version=\"1.0\"?><office:document-content $ns><office:body><office:spreadsheet><table:table table:name=\"Stock\">"
				. '<table:table-row><table:table-cell office:value-type="string"><text:p>Nom</text:p></table:table-cell>'
				. '<table:table-cell table:number-columns-repeated="2"/><table:table-cell office:value-type="string"><text:p>Date d\'achat</text:p></table:table-cell></table:table-row>'
				. '<table:table-row><table:table-cell office:value-type="string"><text:p>Bottes<text:s text:c="2"/>rouges</text:p><text:p>2e ligne</text:p></table:table-cell>'
				. '<table:table-cell office:value-type="float" office:value="3"/><table:table-cell/>'
				. '<table:table-cell office:value-type="date" office:date-value="2024-02-29T00:00:00"/><table:table-cell table:number-columns-repeated="16000"/></table:table-row>'
				. '<table:table-row table:number-rows-repeated="1048000"><table:table-cell table:number-columns-repeated="1024"/></table:table-row>'
				. '</table:table></office:spreadsheet></office:body></office:document-content>',
		]);
		$this->assertSame([
			['Nom', '', '', 'Date d\'achat'],
			["Bottes  rouges\n2e ligne", '3', '', '2024-02-29'],
		], $this->reader->read($path, 'stock.ods'));
	}

	public function testOldExcelFilesAreRefused(): void {
		$this->expectException(ValidationException::class);
		$this->reader->read($this->file("\xD0\xCF\x11\xE0binary"), 'stock.xls');
	}

	public function testBrokenZipIsRefused(): void {
		$this->expectException(ValidationException::class);
		$this->reader->read($this->zip(['xl/workbook.xml' => 'not xml']), 'stock.xlsx');
	}

	public function testExcelDate(): void {
		$this->assertSame('1970-01-01', SpreadsheetReader::excelDate(25569));
		$this->assertSame('2026-12-06', SpreadsheetReader::excelDate(46362));
	}

	public function testNumbersAsStored(): void {
		$this->assertSame('89.9', SpreadsheetReader::number('89.900000000000006'));
		$this->assertSame('1200', SpreadsheetReader::number('1.2E3'));
		$this->assertSame('42', SpreadsheetReader::number('42'));
		$this->assertSame('0.125', SpreadsheetReader::number('0.125'));
		$this->assertSame('abc', SpreadsheetReader::number('abc'));
	}
}
