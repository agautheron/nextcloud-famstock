<?php

declare(strict_types=1);

namespace OCA\FamStock\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * @method string getSlug()
 * @method void setSlug(string $slug)
 * @method string getName()
 * @method void setName(string $name)
 * @method string getIcon()
 * @method void setIcon(string $icon)
 * @method string getSizeLabel()
 * @method void setSizeLabel(string $sizeLabel)
 * @method string getSizeHint()
 * @method void setSizeHint(string $sizeHint)
 * @method int getSortOrder()
 * @method void setSortOrder(int $sortOrder)
 */
class Category extends Entity implements JsonSerializable {
	protected $slug = '';
	protected $name = '';
	protected $icon = '';
	protected $sizeLabel = '';
	protected $sizeHint = '';
	protected $sortOrder = 0;

	public function __construct() {
		$this->addType('sortOrder', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'key' => $this->slug,
			'name' => $this->name,
			'icon' => $this->icon,
			'sizeLabel' => $this->sizeLabel,
			'sizeHint' => $this->sizeHint,
			'sortOrder' => (int)$this->sortOrder,
		];
	}
}
