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
 * @method string|null getFieldDefs()
 * @method void setFieldDefs(?string $fieldDefs)
 */
class Category extends Entity implements JsonSerializable {
	public const OTHER = 'other';

	protected $slug = '';
	protected $name = '';
	protected $icon = '';
	protected $sizeLabel = '';
	protected $sizeHint = '';
	protected $sortOrder = 0;
	/** JSON list of extra fields: [{key, label, type, options?}] */
	protected $fieldDefs = null;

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
			'fields' => $this->getFieldList(),
			'protected' => $this->isProtected(),
		];
	}

	/** The fallback category « Other » can be renamed but not deleted. */
	public function isProtected(): bool {
		return $this->slug === self::OTHER;
	}

	/** @return list<array{key: string, label: string, type: string, options?: list<string>}> */
	public function getFieldList(): array {
		$decoded = is_string($this->fieldDefs) && $this->fieldDefs !== '' ? json_decode($this->fieldDefs, true) : null;
		if (!is_array($decoded)) {
			return [];
		}
		$fields = [];
		foreach ($decoded as $field) {
			if (is_array($field) && isset($field['key'], $field['label'], $field['type'])) {
				$clean = ['key' => (string)$field['key'], 'label' => (string)$field['label'], 'type' => (string)$field['type']];
				if ($clean['type'] === 'choice') {
					$clean['options'] = [];
					foreach (is_array($field['options'] ?? null) ? $field['options'] : [] as $option) {
						if (is_scalar($option)) {
							$clean['options'][] = (string)$option;
						}
					}
				}
				$fields[] = $clean;
			}
		}
		return $fields;
	}

	/** @param list<array{key: string, label: string, type: string, options?: list<string>}> $fields */
	public function setFieldList(array $fields): void {
		$this->setFieldDefs($fields === [] ? null : (string)json_encode($fields, JSON_UNESCAPED_UNICODE));
	}
}
