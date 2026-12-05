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
		];
	}
}
