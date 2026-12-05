<?php

declare(strict_types=1);

namespace OCA\FamStock\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * @method string getCategory()
 * @method void setCategory(string $category)
 * @method string getName()
 * @method void setName(string $name)
 * @method string getBrand()
 * @method void setBrand(string $brand)
 * @method string getOwner()
 * @method void setOwner(string $owner)
 * @method string getSize()
 * @method void setSize(string $size)
 * @method int getQuantity()
 * @method void setQuantity(int $quantity)
 * @method string getLocation()
 * @method void setLocation(string $location)
 * @method string getState()
 * @method void setState(string $state)
 * @method string|null getPurchaseDate()
 * @method void setPurchaseDate(?string $purchaseDate)
 * @method float|null getPrice()
 * @method void setPrice(?float $price)
 * @method string getNotes()
 * @method void setNotes(string $notes)
 * @method bool getHasPhoto()
 * @method void setHasPhoto(bool $hasPhoto)
 * @method string getCreatedBy()
 * @method void setCreatedBy(string $createdBy)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 * @method int getRevision()
 * @method void setRevision(int $revision)
 * @method string|null getExtra()
 * @method void setExtra(?string $extra)
 * @method string|null getLoans()
 * @method void setLoans(?string $loans)
 */
class Item extends Entity implements JsonSerializable {
	protected $category = '';
	protected $name = '';
	protected $brand = '';
	protected $owner = '';
	protected $size = '';
	protected $quantity = 1;
	protected $location = '';
	protected $state = 'good';
	protected $purchaseDate = null;
	protected $price = null;
	protected $notes = '';
	protected $hasPhoto = false;
	protected $createdBy = '';
	protected $createdAt = 0;
	protected $updatedAt = 0;
	protected $revision = 1;
	/** JSON object: values of the category's extra fields (key => string) */
	protected $extra = null;
	/** JSON list of loans, newest last (see LoanService) */
	protected $loans = null;

	public function __construct() {
		$this->addType('quantity', 'integer');
		$this->addType('price', 'float');
		$this->addType('hasPhoto', 'boolean');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
		$this->addType('revision', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'category' => $this->category,
			'name' => $this->name,
			'brand' => $this->brand,
			'owner' => $this->owner,
			'size' => $this->size,
			'quantity' => (int)$this->quantity,
			'location' => $this->location,
			'state' => $this->state,
			'purchaseDate' => $this->purchaseDate,
			'price' => $this->price === null ? null : (float)$this->price,
			'notes' => $this->notes,
			'hasPhoto' => (bool)$this->hasPhoto,
			'createdBy' => $this->createdBy,
			'createdAt' => (int)$this->createdAt,
			'updatedAt' => (int)$this->updatedAt,
			'revision' => (int)$this->revision,
			'extra' => (object)$this->getExtraMap(),
			'loans' => $this->getLoanList(),
		];
	}

	/** @return array<string,string> */
	public function getExtraMap(): array {
		$decoded = is_string($this->extra) && $this->extra !== '' ? json_decode($this->extra, true) : null;
		return is_array($decoded) ? array_map('strval', $decoded) : [];
	}

	/** @param array<string,string> $values */
	public function setExtraMap(array $values): void {
		$this->setExtra($values === [] ? null : (string)json_encode((object)$values, JSON_UNESCAPED_UNICODE));
	}

	/** @return list<array<string,mixed>> */
	public function getLoanList(): array {
		$decoded = is_string($this->loans) && $this->loans !== '' ? json_decode($this->loans, true) : null;
		return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
	}

	/** @param list<array<string,mixed>> $loans */
	public function setLoanList(array $loans): void {
		$this->setLoans($loans === [] ? null : (string)json_encode(array_values($loans), JSON_UNESCAPED_UNICODE));
	}

	/** The loan in progress (not returned yet), if any. */
	public function getActiveLoan(): ?array {
		foreach (array_reverse($this->getLoanList()) as $loan) {
			if (($loan['returned'] ?? null) === null) {
				return $loan;
			}
		}
		return null;
	}
}
