<?php

declare(strict_types=1);

namespace OCA\FamStock\Service;

use OCA\FamStock\Db\Category;
use OCP\IL10N;

/**
 * Adds items from a spreadsheet: suggests which column goes to which field
 * (headers of the CSV export, in English or French, are recognised), then
 * checks every row and creates the valid ones. Existing items are never
 * changed. Rows whose category is unknown go to « Other ».
 */
class ImportService {
	public const MAX_ITEMS = 2000;

	/** Main fields, with the headers recognised for each (besides their translation). */
	private const ALIASES = [
		'category' => ['Category', 'Catégorie', 'Categorie', 'Type d\'objet'],
		'name' => ['Name', 'Name / model', 'Model', 'Item', 'Nom', 'Nom / modèle', 'Modèle', 'Article', 'Désignation'],
		'brand' => ['Brand', 'Make', 'Marque'],
		'owner' => ['Owner', 'Person', 'Who', 'Propriétaire', 'Personne', 'À qui'],
		'size' => ['Size', 'Taille', 'Pointure', 'Dimension'],
		'quantity' => ['Quantity', 'Qty', 'Number', 'Quantité', 'Qté', 'Nombre'],
		'location' => ['Location', 'Place', 'Where', 'Emplacement', 'Lieu', 'Rangement', 'Où'],
		'state' => ['Condition', 'State', 'État', 'Etat'],
		'purchaseDate' => ['Purchase date', 'Bought', 'Date', 'Date d\'achat', 'Acheté le', 'Achat'],
		'price' => ['Price', 'Cost', 'Prix', 'Coût', 'Montant'],
		'notes' => ['Notes', 'Note', 'Comment', 'Comments', 'Remarks', 'Commentaire', 'Commentaires', 'Remarques'],
		'extraText' => ['Other information', 'Autres informations', 'Informations complémentaires'],
	];

	/** Condition labels recognised besides their translation. */
	private const STATE_ALIASES = [
		'new' => ['New', 'Neuf', 'Neuve'],
		'good' => ['Good', 'Bon', 'Bon état', 'OK'],
		'used' => ['Used', 'Usé', 'Usée', 'Usagé', 'Occasion'],
		'worn' => ['Worn out', 'Worn', 'Hors d\'usage', 'Abîmé', 'Très usé'],
		'to_give' => ['To give away / sell', 'To give away', 'To sell', 'À donner / vendre', 'À donner', 'À vendre'],
	];

	private const YES = ['1', 'true', 'yes', 'y', 'x', 'oui', 'o', 'vrai', 'on'];

	public function __construct(
		private CategoryService $categories,
		private ItemService $items,
		private IL10N $l,
	) {
	}

	/**
	 * Fields a column can be imported into: the main fields, then the extra
	 * fields of all categories (matched by label on each row's category).
	 *
	 * @return list<array{id: string, label: string}>
	 */
	public function targets(): array {
		$targets = [];
		foreach (self::ALIASES as $id => $aliases) {
			$targets[] = ['id' => $id, 'label' => $this->l->t($aliases[0])];
		}
		$fields = []; // loose label => [label, category names]
		foreach ($this->categories->findAll() as $category) {
			foreach ($category->getFieldList() as $field) {
				$loose = ItemService::looseText($field['label']);
				$fields[$loose] ??= [$field['label'], []];
				$fields[$loose][1][] = $category->getName();
			}
		}
		foreach ($fields as $loose => [$label, $names]) {
			$targets[] = ['id' => 'field:' . $loose, 'label' => $label . ' (' . implode(', ', $names) . ')'];
		}
		return $targets;
	}

	/**
	 * Column => field suggested from the headers ('' = not imported).
	 *
	 * @param list<string> $headers
	 * @return list<string>
	 */
	public function suggestMapping(array $headers): array {
		$known = [];
		foreach (self::ALIASES as $id => $aliases) {
			foreach ([...$aliases, $this->l->t($aliases[0])] as $alias) {
				$known[ItemService::looseText($alias)] ??= $id;
			}
		}
		foreach ($this->targets() as $target) {
			if (str_starts_with($target['id'], 'field:')) {
				$known[substr($target['id'], 6)] ??= $target['id'];
			}
		}
		$mapping = [];
		$used = [];
		foreach ($headers as $header) {
			$id = $known[ItemService::looseText($header)] ?? '';
			if ($id !== '' && isset($used[$id])) {
				$id = '';
			}
			$used[$id] = true;
			$mapping[] = $id;
		}
		return $mapping;
	}

	/**
	 * Checks the rows (dry run) or creates the items of the valid ones.
	 *
	 * @param list<list<string>> $rows data rows, without the header
	 * @param list<string> $mapping field of each column
	 * @param int $firstLine line number of the first row in the file (for messages)
	 * @return array{created: int, skipped: int, rows: list<array{line: int, item: array<string,mixed>, errors: array<string,string>, warnings: list<string>}>}
	 * @throws ValidationException
	 */
	public function import(array $rows, array $mapping, string $userId, bool $dryRun, int $firstLine = 2): array {
		if (count($rows) > self::MAX_ITEMS) {
			throw new ValidationException(['file' => $this->l->t('At most %d items per import.', [self::MAX_ITEMS])]);
		}
		if (!in_array('name', $mapping, true)) {
			throw new ValidationException(['mapping' => $this->l->t('Choose the column that holds the name of the items.')]);
		}
		$categories = $this->categories->findAll();
		$results = [];
		$created = 0;
		$skipped = 0;
		foreach (array_values($rows) as $index => $row) {
			$row = array_map(static fn ($cell) => is_scalar($cell) ? trim((string)$cell) : '', is_array($row) ? array_values($row) : []);
			if (implode('', $row) === '') {
				continue;
			}
			[$data, $errors, $warnings] = $this->rowData($row, $mapping, $categories);
			if ($errors === []) {
				try {
					if ($dryRun) {
						$this->items->validate($data, true, null, $userId);
					} else {
						$this->items->create($data, $userId);
						$created++;
					}
				} catch (ValidationException $e) {
					$errors = $e->getErrors();
				}
			}
			if ($errors !== []) {
				$skipped++;
			}
			$results[] = ['line' => $firstLine + $index, 'item' => $data, 'errors' => $errors, 'warnings' => $warnings];
		}
		return ['created' => $created, 'skipped' => $skipped, 'rows' => $results];
	}

	/**
	 * Turns one spreadsheet row into the item fields the API takes.
	 *
	 * @param list<string> $row
	 * @param list<string> $mapping
	 * @param Category[] $categories
	 * @return array{0: array<string,mixed>, 1: array<string,string>, 2: list<string>}
	 */
	public function rowData(array $row, array $mapping, array $categories): array {
		$values = [];
		$fieldValues = [];
		foreach ($mapping as $column => $target) {
			$value = $row[$column] ?? '';
			if ($target === '' || $value === '') {
				continue;
			}
			if (str_starts_with($target, 'field:')) {
				$fieldValues[substr($target, 6)] = $value;
			} elseif (!isset($values[$target])) {
				$values[$target] = $value;
			}
		}

		$errors = [];
		$warnings = [];
		$data = ['name' => $values['name'] ?? ''];
		foreach (['brand', 'owner', 'size', 'location', 'notes'] as $field) {
			$data[$field] = $values[$field] ?? '';
		}

		$category = $this->findCategory($values['category'] ?? '', $categories);
		if ($category === null) {
			$category = $this->findCategory(Category::OTHER, $categories);
			if (($values['category'] ?? '') !== '') {
				$warnings[] = $this->l->t('Unknown category "%s": the item goes to "%s".', [$values['category'], $category?->getName() ?? '']);
			}
		}
		$data['category'] = $category?->getSlug() ?? '';

		$quantity = str_replace(',', '.', $values['quantity'] ?? '');
		if ($quantity === '') {
			$data['quantity'] = 1;
		} elseif (is_numeric($quantity) && (float)$quantity === floor((float)$quantity)) {
			$data['quantity'] = (int)$quantity;
		} else {
			$data['quantity'] = $values['quantity'];
		}

		if (($values['state'] ?? '') === '') {
			$data['state'] = 'good';
		} else {
			$state = $this->findState($values['state']);
			if ($state === null) {
				$errors['state'] = $this->l->t('Unknown condition "%s".', [$values['state']]);
			} else {
				$data['state'] = $state;
			}
		}

		$date = $values['purchaseDate'] ?? '';
		$data['purchaseDate'] = $date === '' ? null : (self::parseDate($date) ?? $date);
		$price = $values['price'] ?? '';
		$data['price'] = $price === '' ? null : (self::parsePrice($price) ?? $price);

		// extra fields: dedicated columns first, then "Label: value | …" text
		if (isset($values['extraText'])) {
			foreach (explode('|', $values['extraText']) as $part) {
				$pair = explode(':', $part, 2);
				if (count($pair) === 2 && trim($pair[0]) !== '' && trim($pair[1]) !== '') {
					$fieldValues[ItemService::looseText($pair[0])] ??= trim($pair[1]);
				}
			}
		}
		$extra = [];
		foreach ($category?->getFieldList() ?? [] as $field) {
			$value = $fieldValues[ItemService::looseText($field['label'])] ?? null;
			if ($value === null) {
				continue;
			}
			$extra[$field['key']] = match ($field['type']) {
				'bool' => in_array(ItemService::looseText($value), self::YES, true)
					|| in_array(ItemService::looseText($value), [ItemService::looseText($this->l->t('yes'))], true) ? '1' : '',
				'date' => self::parseDate($value) ?? $value,
				'number' => (string)(self::parsePrice($value) ?? $value),
				'choice' => ItemService::matchOption($value, $field['options'] ?? []) ?? $value,
				default => $value,
			};
		}
		$data['extra'] = array_filter($extra, static fn ($v) => $v !== '');
		return [$data, $errors, $warnings];
	}

	/** @param Category[] $categories */
	private function findCategory(string $value, array $categories): ?Category {
		$wanted = ItemService::looseText($value);
		if ($wanted === '') {
			return null;
		}
		foreach ($categories as $category) {
			if ($wanted === ItemService::looseText($category->getName()) || $wanted === ItemService::looseText(str_replace('_', ' ', $category->getSlug()))) {
				return $category;
			}
		}
		return null;
	}

	private function findState(string $value): ?string {
		$wanted = ItemService::looseText($value);
		foreach (self::STATE_ALIASES as $id => $aliases) {
			foreach ([$id, ...$aliases, $this->l->t($aliases[0])] as $alias) {
				if (ItemService::looseText($alias) === $wanted) {
					return $id;
				}
			}
		}
		return null;
	}

	/**
	 * YYYY-MM-DD, DD/MM/YYYY (or MM/DD/YYYY when the day cannot be the
	 * first number), DD.MM.YY, a date-time, or an Excel day number.
	 */
	public static function parseDate(string $value): ?string {
		$value = trim($value);
		if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T ].*)?$/', $value, $m)) {
			[$y, $mo, $d] = [(int)$m[1], (int)$m[2], (int)$m[3]];
		} elseif (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2}|\d{4})(?: .*)?$/', $value, $m)) {
			[$d, $mo, $y] = [(int)$m[1], (int)$m[2], (int)$m[3]];
			if ($mo > 12 && $d <= 12) {
				[$d, $mo] = [$mo, $d];
			}
			if ($y < 100) {
				$y += $y < 70 ? 2000 : 1900;
			}
		} elseif (preg_match('/^\d{5}(?:\.\d+)?$/', $value) && (float)$value > 20000 && (float)$value < 80000) {
			return SpreadsheetReader::excelDate((float)$value);
		} else {
			return null;
		}
		return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
	}

	/** "1 234,50 €", "$1,234.50", "12" -> 1234.5, 1234.5, 12 */
	public static function parsePrice(string $value): ?float {
		$clean = (string)preg_replace('/[^\d,.\-]/u', '', $value);
		if ($clean === '') {
			return null;
		}
		$comma = strrpos($clean, ',');
		$dot = strrpos($clean, '.');
		if ($comma !== false && $dot !== false) {
			// the last separator is the decimal one
			$clean = $comma > $dot ? str_replace(['.', ','], ['', '.'], $clean) : str_replace(',', '', $clean);
		} elseif ($comma !== false) {
			$clean = substr_count($clean, ',') === 1 ? str_replace(',', '.', $clean) : str_replace(',', '', $clean);
		} elseif ($dot !== false && substr_count($clean, '.') > 1) {
			$clean = str_replace('.', '', $clean);
		}
		return is_numeric($clean) ? (float)$clean : null;
	}
}
