<?php

declare(strict_types=1);

namespace OCA\FamStock\Service;

use OCA\FamStock\Db\Item;
use OCA\FamStock\Db\ItemMapper;
use OCA\FamStock\Db\TombstoneMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;

class ItemService {
	public const STATES = ['new', 'good', 'used', 'worn', 'to_give'];

	/** field => max length */
	private const TEXT_FIELDS = [
		'name' => 200,
		'brand' => 100,
		'owner' => 100,
		'size' => 50,
		'location' => 100,
		'notes' => 5000,
	];

	public function __construct(
		private ItemMapper $mapper,
		private TombstoneMapper $tombstones,
		private CategoryService $categories,
		private PhotoService $photos,
		private ITimeFactory $time,
		private IL10N $l,
		private LoanService $loans,
	) {
	}

	/** @return Item[] */
	public function findAll(?string $category = null): array {
		if ($category !== null && $category !== '' && !$this->categories->exists($category)) {
			throw new ValidationException(['category' => $this->l->t('Unknown category.')]);
		}
		return $this->mapper->findAll($category === '' ? null : $category);
	}

	/**
	 * Everything a client needs to catch up since its last sync.
	 * Clients should keep `serverTime` and send it back as `since` next time;
	 * the comparison is inclusive so nothing is lost within the same second.
	 *
	 * @return array{items: Item[], deleted: int[], serverTime: int, full: bool}
	 */
	public function changesSince(?int $since): array {
		$now = $this->time->getTime();
		if ($since === null || $since <= 0) {
			return ['items' => $this->mapper->findAll(), 'deleted' => [], 'serverTime' => $now, 'full' => true];
		}
		return [
			'items' => $this->mapper->findUpdatedSince($since),
			'deleted' => $this->tombstones->findSince($since),
			'serverTime' => $now,
			'full' => false,
		];
	}

	/** @throws NotFoundException */
	public function find(int $id): Item {
		try {
			return $this->mapper->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException($this->l->t('Item not found.'));
		}
	}

	/** @throws ValidationException */
	public function create(array $data, string $userId): Item {
		$clean = $this->validate($data, true, null, $userId);
		$item = new Item();
		$this->apply($item, $clean);
		$now = $this->time->getTime();
		$item->setCreatedBy($userId);
		$item->setCreatedAt($now);
		$item->setUpdatedAt($now);
		$item->setHasPhoto(false);
		$item->setRevision(1);
		return $this->mapper->insert($item);
	}

	/**
	 * @param int|null $baseRevision revision the client edited; a different
	 *                               current revision means a concurrent change
	 * @throws ValidationException|NotFoundException|ConflictException
	 */
	public function update(int $id, array $data, ?int $baseRevision = null, string $userId = ''): Item {
		$item = $this->find($id);
		$this->checkRevision($item, $baseRevision);
		$clean = $this->validate($data, false, $item, $userId);
		$this->apply($item, $clean);
		return $this->touch($item);
	}

	/** @throws NotFoundException|ConflictException */
	public function delete(int $id, ?int $baseRevision = null): Item {
		$item = $this->find($id);
		$this->checkRevision($item, $baseRevision);
		$this->photos->delete($id);
		$this->tombstones->add($id, $this->time->getTime());
		return $this->mapper->delete($item);
	}

	/** @throws NotFoundException|ValidationException */
	public function setPhoto(int $id, string $imageData): Item {
		$item = $this->find($id);
		$this->photos->store($id, $imageData);
		$item->setHasPhoto(true);
		return $this->touch($item);
	}

	/** @throws NotFoundException */
	public function removePhoto(int $id): Item {
		$item = $this->find($id);
		$this->photos->delete($id);
		$item->setHasPhoto(false);
		return $this->touch($item);
	}

	/**
	 * Validates and normalises user input.
	 *
	 * @param bool $full true on creation (required fields must be present)
	 * @param Item|null $current item being updated (for its category and loans)
	 * @return array<string,mixed> only the fields that were provided
	 * @throws ValidationException
	 */
	public function validate(array $data, bool $full, ?Item $current = null, string $userId = ''): array {
		$errors = [];
		$clean = [];

		if ($full || array_key_exists('category', $data)) {
			$category = is_string($data['category'] ?? null) ? $data['category'] : '';
			if (!$this->categories->exists($category)) {
				$errors['category'] = $this->l->t('Unknown category.');
			} else {
				$clean['category'] = $category;
			}
		}

		foreach (self::TEXT_FIELDS as $field => $max) {
			if (!$full && !array_key_exists($field, $data)) {
				continue;
			}
			$value = $data[$field] ?? '';
			if ($value === null) {
				$value = '';
			}
			if (!is_scalar($value)) {
				$errors[$field] = $this->l->t('Invalid value.');
				continue;
			}
			$value = trim((string)$value);
			if (mb_strlen($value) > $max) {
				$errors[$field] = $this->l->t('At most %d characters.', [$max]);
				continue;
			}
			$clean[$field] = $value;
		}
		if (array_key_exists('name', $clean) && $clean['name'] === '') {
			$errors['name'] = $this->l->t('The name is required.');
		}

		if ($full || array_key_exists('quantity', $data)) {
			$quantity = $data['quantity'] ?? 1;
			if (is_string($quantity) && preg_match('/^\s*\d+\s*$/', $quantity)) {
				$quantity = (int)$quantity;
			}
			if (!is_int($quantity) || $quantity < 0 || $quantity > 9999) {
				$errors['quantity'] = $this->l->t('Quantity must be between 0 and 9999.');
			} else {
				$clean['quantity'] = $quantity;
			}
		}

		if ($full || array_key_exists('state', $data)) {
			$state = $data['state'] ?? 'good';
			if (!in_array($state, self::STATES, true)) {
				$errors['state'] = $this->l->t('Unknown condition.');
			} else {
				$clean['state'] = $state;
			}
		}

		if ($full || array_key_exists('purchaseDate', $data)) {
			$date = $data['purchaseDate'] ?? null;
			if ($date === null || $date === '') {
				$clean['purchaseDate'] = null;
			} elseif (!is_string($date) || !self::isValidDate($date)) {
				$errors['purchaseDate'] = $this->l->t('Invalid date (YYYY-MM-DD).');
			} else {
				$clean['purchaseDate'] = $date;
			}
		}

		if ($full || array_key_exists('price', $data)) {
			$price = $data['price'] ?? null;
			if (is_string($price)) {
				$price = trim(str_replace(',', '.', $price));
			}
			if ($price === null || $price === '') {
				$clean['price'] = null;
			} elseif (!is_numeric($price) || (float)$price < 0 || (float)$price > 1000000) {
				$errors['price'] = $this->l->t('Invalid price.');
			} else {
				$clean['price'] = round((float)$price, 2);
			}
		}

		if ($full || array_key_exists('extra', $data)) {
			$category = $clean['category'] ?? $current?->getCategory() ?? '';
			try {
				$clean['extraMap'] = $this->validateExtra($data['extra'] ?? null, $category, $current?->getExtraMap() ?? []);
			} catch (ValidationException $e) {
				$errors += $e->getErrors();
			}
		}

		if (array_key_exists('loans', $data)) {
			try {
				$clean['loanList'] = $this->loans->validate($data['loans'], $current?->getLoanList() ?? [], $userId);
			} catch (ValidationException $e) {
				$errors += $e->getErrors();
			}
		}

		if ($errors !== []) {
			throw new ValidationException($errors);
		}
		return $clean;
	}

	/**
	 * Values of the category's extra fields, normalised to strings:
	 * number "12.5", date "YYYY-MM-DD", yes/no "1" (absent = no).
	 * Values of fields the category no longer has are kept as they are.
	 * A list of choices takes one of its options (any letter case), or keeps
	 * the stored value if that option was removed since.
	 *
	 * @param array<string,string> $current values stored on the item
	 * @return array<string,string>
	 * @throws ValidationException
	 */
	public function validateExtra(mixed $input, string $category, array $current = []): array {
		if ($input === null || $input === '' || $input === []) {
			return [];
		}
		if (!is_array($input) || count($input) > 50) {
			throw new ValidationException(['extra' => $this->l->t('Invalid value.')]);
		}
		$types = [];
		$options = [];
		foreach ($this->categories->fieldsOf($category) as $field) {
			$types[$field['key']] = $field['type'];
			$options[$field['key']] = $field['options'] ?? [];
		}
		$clean = [];
		$errors = [];
		foreach ($input as $key => $value) {
			$key = (string)$key;
			if (!preg_match('/^[a-z0-9_]{1,40}$/', $key)) {
				continue;
			}
			if (is_bool($value)) {
				$value = $value ? '1' : '';
			}
			if (!is_scalar($value) && $value !== null) {
				$errors['extra.' . $key] = $this->l->t('Invalid value.');
				continue;
			}
			$value = trim((string)$value);
			switch ($types[$key] ?? 'text') {
				case 'number':
					$value = str_replace(',', '.', $value);
					if ($value !== '' && !is_numeric($value)) {
						$errors['extra.' . $key] = $this->l->t('A number is expected.');
						continue 2;
					}
					break;
				case 'date':
					if ($value !== '' && !self::isValidDate($value)) {
						$errors['extra.' . $key] = $this->l->t('Invalid date (YYYY-MM-DD).');
						continue 2;
					}
					break;
				case 'bool':
					$value = in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true) ? '1' : '';
					break;
				case 'choice':
					if ($value === '' || $value === ($current[$key] ?? null)) {
						break;
					}
					$match = self::matchOption($value, $options[$key] ?? []);
					if ($match === null) {
						$errors['extra.' . $key] = $this->l->t('Choose one of: %s.', [implode(', ', $options[$key] ?? [])]);
						continue 2;
					}
					$value = $match;
					break;
				default:
					if (mb_strlen($value) > 500) {
						$errors['extra.' . $key] = $this->l->t('At most %d characters.', [500]);
						continue 2;
					}
			}
			if ($value !== '') {
				$clean[$key] = $value;
			}
		}
		if ($errors !== []) {
			throw new ValidationException($errors);
		}
		return $clean;
	}

	/**
	 * The option matching [value], ignoring letter case and accents.
	 *
	 * @param list<string> $options
	 */
	public static function matchOption(string $value, array $options): ?string {
		$wanted = self::looseText($value);
		foreach ($options as $option) {
			if (self::looseText($option) === $wanted) {
				return $option;
			}
		}
		return null;
	}

	/** "Été " -> "ete": compares labels typed by hand or coming from a spreadsheet. */
	public static function looseText(string $text): string {
		$text = mb_strtolower(trim($text));
		$ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : false;
		$text = is_string($ascii) && $ascii !== '' ? $ascii : $text;
		return trim((string)preg_replace('/[^a-z0-9]+/', ' ', $text));
	}

	/** @throws ConflictException */
	private function checkRevision(Item $item, ?int $baseRevision): void {
		if ($baseRevision !== null && $baseRevision !== $item->getRevision()) {
			throw new ConflictException($item, $this->l->t('This item was modified by someone else in the meantime.'));
		}
	}

	private function touch(Item $item): Item {
		$item->setUpdatedAt($this->time->getTime());
		$item->setRevision($item->getRevision() + 1);
		return $this->mapper->update($item);
	}

	public static function isValidDate(string $date): bool {
		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
			return false;
		}
		return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
	}

	private function apply(Item $item, array $clean): void {
		foreach ($clean as $field => $value) {
			match ($field) {
				'extraMap' => $item->setExtraMap($value),
				'loanList' => $item->setLoanList($value),
				default => $item->{'set' . ucfirst($field)}($value),
			};
		}
	}
}
