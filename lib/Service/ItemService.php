<?php

declare(strict_types=1);

namespace OCA\FamStock\Service;

use OCA\FamStock\Db\Item;
use OCA\FamStock\Db\ItemMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;

class ItemService {
	public const CATEGORIES = ['shoes', 'bike', 'ski', 'ski_boots'];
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
		private PhotoService $photos,
		private ITimeFactory $time,
	) {
	}

	/** @return Item[] */
	public function findAll(?string $category = null): array {
		if ($category !== null && $category !== '' && !in_array($category, self::CATEGORIES, true)) {
			throw new ValidationException(['category' => 'Catégorie inconnue.']);
		}
		return $this->mapper->findAll($category === '' ? null : $category);
	}

	/** @throws NotFoundException */
	public function find(int $id): Item {
		try {
			return $this->mapper->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Article introuvable.');
		}
	}

	/** @throws ValidationException */
	public function create(array $data, string $userId): Item {
		$clean = $this->validate($data, true);
		$item = new Item();
		$this->apply($item, $clean);
		$now = $this->time->getTime();
		$item->setCreatedBy($userId);
		$item->setCreatedAt($now);
		$item->setUpdatedAt($now);
		$item->setHasPhoto(false);
		return $this->mapper->insert($item);
	}

	/** @throws ValidationException|NotFoundException */
	public function update(int $id, array $data): Item {
		$item = $this->find($id);
		$clean = $this->validate($data, false);
		$this->apply($item, $clean);
		$item->setUpdatedAt($this->time->getTime());
		return $this->mapper->update($item);
	}

	/** @throws NotFoundException */
	public function delete(int $id): Item {
		$item = $this->find($id);
		$this->photos->delete($id);
		return $this->mapper->delete($item);
	}

	/** @throws NotFoundException|ValidationException */
	public function setPhoto(int $id, string $imageData): Item {
		$item = $this->find($id);
		$this->photos->store($id, $imageData);
		$item->setHasPhoto(true);
		$item->setUpdatedAt($this->time->getTime());
		return $this->mapper->update($item);
	}

	/** @throws NotFoundException */
	public function removePhoto(int $id): Item {
		$item = $this->find($id);
		$this->photos->delete($id);
		$item->setHasPhoto(false);
		$item->setUpdatedAt($this->time->getTime());
		return $this->mapper->update($item);
	}

	/**
	 * Validates and normalises user input.
	 *
	 * @param bool $full true on creation (required fields must be present)
	 * @return array<string,mixed> only the fields that were provided
	 * @throws ValidationException
	 */
	public function validate(array $data, bool $full): array {
		$errors = [];
		$clean = [];

		if ($full || array_key_exists('category', $data)) {
			$category = is_string($data['category'] ?? null) ? $data['category'] : '';
			if (!in_array($category, self::CATEGORIES, true)) {
				$errors['category'] = 'Catégorie inconnue.';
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
				$errors[$field] = 'Valeur invalide.';
				continue;
			}
			$value = trim((string)$value);
			if (mb_strlen($value) > $max) {
				$errors[$field] = "Maximum $max caractères.";
				continue;
			}
			$clean[$field] = $value;
		}
		if (array_key_exists('name', $clean) && $clean['name'] === '') {
			$errors['name'] = 'Le nom est obligatoire.';
		}

		if ($full || array_key_exists('quantity', $data)) {
			$quantity = $data['quantity'] ?? 1;
			if (is_string($quantity) && preg_match('/^\s*\d+\s*$/', $quantity)) {
				$quantity = (int)$quantity;
			}
			if (!is_int($quantity) || $quantity < 0 || $quantity > 9999) {
				$errors['quantity'] = 'Quantité entre 0 et 9999.';
			} else {
				$clean['quantity'] = $quantity;
			}
		}

		if ($full || array_key_exists('state', $data)) {
			$state = $data['state'] ?? 'good';
			if (!in_array($state, self::STATES, true)) {
				$errors['state'] = 'État inconnu.';
			} else {
				$clean['state'] = $state;
			}
		}

		if ($full || array_key_exists('purchaseDate', $data)) {
			$date = $data['purchaseDate'] ?? null;
			if ($date === null || $date === '') {
				$clean['purchaseDate'] = null;
			} elseif (!is_string($date) || !self::isValidDate($date)) {
				$errors['purchaseDate'] = 'Date invalide (AAAA-MM-JJ).';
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
				$errors['price'] = 'Prix invalide.';
			} else {
				$clean['price'] = round((float)$price, 2);
			}
		}

		if ($errors !== []) {
			throw new ValidationException($errors);
		}
		return $clean;
	}

	private static function isValidDate(string $date): bool {
		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
			return false;
		}
		return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
	}

	private function apply(Item $item, array $clean): void {
		foreach ($clean as $field => $value) {
			$item->{'set' . ucfirst($field)}($value);
		}
	}
}
