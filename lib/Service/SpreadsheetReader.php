<?php

declare(strict_types=1);

namespace OCA\FamStock\Service;

use DOMDocument;
use DOMElement;
use DOMNode;
use OCP\IL10N;
use ZipArchive;

/**
 * Reads the first sheet of a CSV, XLSX (Excel) or ODS (LibreOffice) file
 * into rows of strings, without any external library.
 *
 * Dates typed as dates in a spreadsheet come out as YYYY-MM-DD; numbers as
 * they are stored ("12.5"). Empty rows are dropped, trailing empty cells
 * trimmed.
 */
class SpreadsheetReader {
	public const MAX_ROWS = 2001; // header + 2000 items
	public const MAX_COLUMNS = 100;
	private const MAX_XML_BYTES = 50 * 1024 * 1024;

	public function __construct(
		private IL10N $l,
	) {
	}

	/**
	 * @return list<list<string>>
	 * @throws ValidationException
	 */
	public function read(string $path, string $filename = ''): array {
		$extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
		$head = (string)file_get_contents($path, false, null, 0, 4);
		if (str_starts_with($head, "PK\x03\x04")) {
			$zip = new ZipArchive();
			if ($zip->open($path, ZipArchive::RDONLY) !== true) {
				throw $this->unreadable();
			}
			try {
				if ($zip->locateName('xl/workbook.xml') !== false) {
					return $this->clean($this->readXlsx($zip));
				}
				if ($zip->locateName('content.xml') !== false) {
					return $this->clean($this->readOds($zip));
				}
			} finally {
				$zip->close();
			}
			throw new ValidationException(['file' => $this->l->t('Unsupported file: use CSV, XLSX (Excel) or ODS (LibreOffice).')]);
		}
		if (in_array($extension, ['xls', 'xlsx', 'ods', 'numbers'], true)) {
			throw new ValidationException(['file' => $this->l->t('Unsupported file: use CSV, XLSX (Excel) or ODS (LibreOffice).')]);
		}
		return $this->clean($this->readCsv((string)file_get_contents($path)));
	}

	// ---------- CSV ----------

	/** @return list<list<string>> */
	public function readCsv(string $text): array {
		$text = self::toUtf8($text);
		$delimiter = self::guessDelimiter($text);
		$stream = fopen('php://temp', 'r+b');
		fwrite($stream, $text);
		rewind($stream);
		$rows = [];
		while (count($rows) < self::MAX_ROWS + 50 && ($row = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
			$rows[] = array_map(static fn ($cell) => (string)$cell, $row);
		}
		fclose($stream);
		return $rows;
	}

	/** UTF-8 without BOM, from UTF-8, UTF-16 (with BOM) or Windows-1252. */
	public static function toUtf8(string $text): string {
		if (str_starts_with($text, "\xEF\xBB\xBF")) {
			return substr($text, 3);
		}
		if (str_starts_with($text, "\xFF\xFE")) {
			return (string)mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE');
		}
		if (str_starts_with($text, "\xFE\xFF")) {
			return (string)mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16BE');
		}
		if (!mb_check_encoding($text, 'UTF-8')) {
			return (string)mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
		}
		return $text;
	}

	/** The separator found most often on the first line, outside quotes. */
	public static function guessDelimiter(string $text): string {
		$line = '';
		$quoted = false;
		$length = min(strlen($text), 65536);
		for ($i = 0; $i < $length; $i++) {
			$char = $text[$i];
			if ($char === '"') {
				$quoted = !$quoted;
			} elseif (!$quoted && ($char === "\n" || $char === "\r")) {
				break;
			} elseif (!$quoted) {
				$line .= $char;
			}
		}
		$best = ';';
		$bestCount = 0;
		foreach ([';', ',', "\t", '|'] as $candidate) {
			$count = substr_count($line, $candidate);
			if ($count > $bestCount) {
				$best = $candidate;
				$bestCount = $count;
			}
		}
		return $best;
	}

	// ---------- XLSX ----------

	/**
	 * @return list<list<string>>
	 * @throws ValidationException
	 */
	private function readXlsx(ZipArchive $zip): array {
		$sheetPath = $this->firstSheetPath($zip);
		$shared = [];
		$strings = $this->xml($zip, 'xl/sharedStrings.xml', false);
		if ($strings !== null) {
			foreach (self::byName($strings, 'si') as $si) {
				$text = '';
				foreach (self::byName($si, 't') as $t) {
					$text .= $t->textContent;
				}
				$shared[] = $text;
			}
		}
		$dateStyles = $this->xlsxDateStyles($zip);

		$sheet = $this->xml($zip, $sheetPath, true);
		$rows = [];
		foreach (self::byName($sheet, 'row') as $rowNode) {
			if (count($rows) >= self::MAX_ROWS + 50) {
				break;
			}
			$row = [];
			$next = 0;
			foreach (self::byName($rowNode, 'c') as $cell) {
				$ref = $cell->getAttribute('r');
				$column = $ref !== '' ? self::columnIndex($ref) : $next;
				$next = $column + 1;
				if ($column >= self::MAX_COLUMNS) {
					continue;
				}
				$type = $cell->getAttribute('t');
				$value = '';
				$v = self::firstByName($cell, 'v');
				if ($type === 'inlineStr') {
					foreach (self::byName($cell, 't') as $t) {
						$value .= $t->textContent;
					}
				} elseif ($v !== null) {
					$raw = $v->textContent;
					if ($type === 's') {
						$value = $shared[(int)$raw] ?? '';
					} elseif ($type === 'b') {
						$value = $raw === '1' ? 'TRUE' : 'FALSE';
					} elseif (($type === '' || $type === 'n') && is_numeric($raw)
						&& isset($dateStyles[(int)$cell->getAttribute('s')])) {
						$value = self::excelDate((float)$raw);
					} elseif ($type === '' || $type === 'n') {
						$value = self::number($raw);
					} else {
						$value = $raw;
					}
				}
				$row += array_fill(0, $column, '');
				$row[$column] = $value;
			}
			ksort($row);
			$rows[] = array_values($row);
		}
		return $rows;
	}

	/** @throws ValidationException */
	private function firstSheetPath(ZipArchive $zip): string {
		$workbook = $this->xml($zip, 'xl/workbook.xml', true);
		$sheet = self::firstByName($workbook, 'sheet');
		$relId = $sheet?->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id') ?? '';
		$rels = $this->xml($zip, 'xl/_rels/workbook.xml.rels', false);
		if ($rels !== null && $relId !== '') {
			foreach (self::byName($rels, 'Relationship') as $rel) {
				if ($rel->getAttribute('Id') === $relId) {
					$target = $rel->getAttribute('Target');
					return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . $target;
				}
			}
		}
		return 'xl/worksheets/sheet1.xml';
	}

	/**
	 * Cell styles (index in cellXfs) whose number format is a date.
	 *
	 * @return array<int,true>
	 */
	private function xlsxDateStyles(ZipArchive $zip): array {
		$styles = $this->xml($zip, 'xl/styles.xml', false);
		if ($styles === null) {
			return [];
		}
		$custom = [];
		foreach (self::byName($styles, 'numFmt') as $format) {
			$code = (string)preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', $format->getAttribute('formatCode'));
			$custom[(int)$format->getAttribute('numFmtId')] = preg_match('/[dy]|m{3,}/i', $code) === 1
				|| (preg_match('/m/i', $code) === 1 && preg_match('/[hs]/i', $code) !== 1);
		}
		$dates = [];
		$xfs = self::firstByName($styles, 'cellXfs');
		if ($xfs === null) {
			return [];
		}
		$index = 0;
		foreach ($xfs->childNodes as $xf) {
			if (!$xf instanceof DOMElement || $xf->localName !== 'xf') {
				continue;
			}
			$id = (int)$xf->getAttribute('numFmtId');
			if (($id >= 14 && $id <= 17) || ($custom[$id] ?? false)) {
				$dates[$index] = true;
			}
			$index++;
		}
		return $dates;
	}

	/** "89.900000000000006" (binary float as stored) -> "89.9" */
	public static function number(string $raw): string {
		if (!is_numeric($raw) || !preg_match('/[.eE]/', $raw)) {
			return $raw;
		}
		$value = round((float)$raw, 9);
		$text = rtrim(rtrim(number_format($value, 9, '.', ''), '0'), '.');
		return $text === '-0' ? '0' : $text;
	}

	/** Excel serial day number (1900 date system) -> YYYY-MM-DD. */
	public static function excelDate(float $serial): string {
		$days = (int)floor($serial);
		return gmdate('Y-m-d', ($days - 25569) * 86400);
	}

	/** "AB12" -> 27 */
	private static function columnIndex(string $ref): int {
		$letters = strtoupper((string)preg_replace('/[^A-Za-z]/', '', $ref));
		$index = 0;
		for ($i = 0; $i < strlen($letters); $i++) {
			$index = $index * 26 + (ord($letters[$i]) - 64);
		}
		return max(0, $index - 1);
	}

	// ---------- ODS ----------

	/**
	 * @return list<list<string>>
	 * @throws ValidationException
	 */
	private function readOds(ZipArchive $zip): array {
		$content = $this->xml($zip, 'content.xml', true);
		$table = self::firstByName($content, 'table');
		if ($table === null) {
			return [];
		}
		$rows = [];
		foreach (self::byName($table, 'table-row') as $rowNode) {
			if (count($rows) >= self::MAX_ROWS + 50) {
				break;
			}
			$row = [];
			$pendingEmpty = 0;
			foreach ($rowNode->childNodes as $cell) {
				if (!$cell instanceof DOMElement || !in_array($cell->localName, ['table-cell', 'covered-table-cell'], true)) {
					continue;
				}
				$repeat = max(1, (int)self::attr($cell, 'number-columns-repeated'));
				$value = self::odsValue($cell);
				if ($value === '') {
					$pendingEmpty += $repeat;
					continue;
				}
				// empty cells only matter when a filled one follows
				for (; $pendingEmpty > 0 && count($row) < self::MAX_COLUMNS; $pendingEmpty--) {
					$row[] = '';
				}
				$pendingEmpty = 0;
				for ($i = 0; $i < min($repeat, self::MAX_COLUMNS) && count($row) < self::MAX_COLUMNS; $i++) {
					$row[] = $value;
				}
			}
			if ($row === []) {
				continue; // empty rows, often repeated a million times at the end
			}
			$repeat = min(max(1, (int)self::attr($rowNode, 'number-rows-repeated')), self::MAX_ROWS);
			for ($i = 0; $i < $repeat; $i++) {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	private static function odsValue(DOMElement $cell): string {
		$type = self::attr($cell, 'value-type');
		switch ($type) {
			case 'date':
				return substr(self::attr($cell, 'date-value'), 0, 10);
			case 'float':
			case 'currency':
			case 'percentage':
				return self::number(self::attr($cell, 'value'));
			case 'boolean':
				return self::attr($cell, 'boolean-value') === 'true' ? 'TRUE' : 'FALSE';
		}
		$lines = [];
		foreach ($cell->childNodes as $p) {
			if ($p instanceof DOMElement && $p->localName === 'p') {
				$lines[] = self::odsText($p);
			}
		}
		return implode("\n", $lines);
	}

	/** Text of a paragraph, with <text:s/> spaces and tabs expanded. */
	private static function odsText(DOMNode $node): string {
		$text = '';
		foreach ($node->childNodes as $child) {
			if ($child instanceof DOMElement) {
				$text .= match ($child->localName) {
					's' => str_repeat(' ', max(1, (int)self::attr($child, 'c'))),
					'tab' => "\t",
					'line-break' => "\n",
					'annotation' => '',
					default => self::odsText($child),
				};
			} else {
				$text .= $child->textContent;
			}
		}
		return $text;
	}

	/** Attribute by local name, whatever its namespace prefix. */
	private static function attr(DOMElement $element, string $name): string {
		foreach ($element->attributes ?? [] as $attribute) {
			if ($attribute->localName === $name) {
				return (string)$attribute->nodeValue;
			}
		}
		return '';
	}

	// ---------- helpers ----------

	/** @throws ValidationException */
	private function xml(ZipArchive $zip, string $name, bool $required): ?DOMDocument {
		$stat = $zip->statName($name);
		if ($stat === false) {
			if ($required) {
				throw $this->unreadable();
			}
			return null;
		}
		if ($stat['size'] > self::MAX_XML_BYTES) {
			throw new ValidationException(['file' => $this->l->t('The file is too large.')]);
		}
		$data = $zip->getFromName($name);
		$document = new DOMDocument();
		// no network, no entity expansion
		if ($data === false || !@$document->loadXML($data, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
			throw $this->unreadable();
		}
		return $document;
	}

	/** @return list<DOMElement> */
	private static function byName(DOMNode $node, string $localName): array {
		$found = [];
		if ($node instanceof DOMDocument || $node instanceof DOMElement) {
			foreach ($node->getElementsByTagNameNS('*', $localName) as $element) {
				$found[] = $element;
			}
		}
		return $found;
	}

	private static function firstByName(DOMNode $node, string $localName): ?DOMElement {
		return self::byName($node, $localName)[0] ?? null;
	}

	/**
	 * @param list<list<string>> $rows
	 * @return list<list<string>>
	 */
	private function clean(array $rows): array {
		$clean = [];
		foreach ($rows as $row) {
			$row = array_slice(array_map(static fn (string $cell) => trim(str_replace(["\r\n", "\r"], "\n", $cell)), $row), 0, self::MAX_COLUMNS);
			while ($row !== [] && end($row) === '') {
				array_pop($row);
			}
			if ($row !== []) {
				$clean[] = $row;
			}
		}
		return $clean;
	}

	private function unreadable(): ValidationException {
		return new ValidationException(['file' => $this->l->t('The file could not be read.')]);
	}
}
