<?php

declare(strict_types=1);

namespace OCA\FamStock\Service;

use OCA\FamStock\Db\Category;
use OCA\FamStock\Db\CategoryMapper;
use OCA\FamStock\Db\ItemMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;

class CategoryService {
	private const LIMITS = ['name' => 100, 'icon' => 16, 'sizeLabel' => 100, 'sizeHint' => 100];
	public const FIELD_TYPES = ['text', 'number', 'date', 'bool', 'choice'];
	private const MAX_OPTIONS = 50;
	private const MAX_FIELDS = 30;

	/** @var Category[]|null */
	private ?array $cache = null;

	public function __construct(
		private CategoryMapper $mapper,
		private ItemMapper $items,
		private IL10N $l,
	) {
	}

	/** @return Category[] */
	public function findAll(): array {
		if ($this->cache === null) {
			$this->cache = $this->mapper->findAll();
		}
		return $this->cache;
	}

	/** @return list<array{key: string, label: string, type: string, options?: list<string>}> */
	public function fieldsOf(string $slug): array {
		foreach ($this->findAll() as $category) {
			if ($category->getSlug() === $slug) {
				return $category->getFieldList();
			}
		}
		return [];
	}

	public function exists(string $slug): bool {
		foreach ($this->findAll() as $category) {
			if ($category->getSlug() === $slug) {
				return true;
			}
		}
		return false;
	}

	/** @throws ValidationException */
	public function create(array $data): Category {
		$clean = $this->validate($data, true);
		$category = new Category();
		$category->setSlug($this->uniqueSlug((string)$clean['name']));
		$this->apply($category, $clean);
		$category->setSortOrder($this->mapper->maxSortOrder() + 1);
		$this->cache = null;
		return $this->mapper->insert($category);
	}

	/** @throws ValidationException|NotFoundException */
	public function update(int $id, array $data): Category {
		$category = $this->find($id);
		$this->apply($category, $this->validate($data, false, $category->getFieldList()));
		$this->cache = null;
		return $this->mapper->update($category);
	}

	/**
	 * A category can only be deleted when no item uses it any more.
	 *
	 * @throws ValidationException|NotFoundException
	 */
	public function delete(int $id): Category {
		$category = $this->find($id);
		if ($category->isProtected()) {
			throw new ValidationException(['category' => $this->l->t('This category receives items without a known category: it can be renamed but not deleted.')]);
		}
		$count = $this->items->countByCategory($category->getSlug());
		if ($count > 0) {
			throw new ValidationException(['category' => $this->l->n(
				'This category still contains %n item. Move or delete it first.',
				'This category still contains %n items. Move or delete them first.',
				$count,
			)]);
		}
		$this->cache = null;
		return $this->mapper->delete($category);
	}

	/**
	 * @param int[] $ids category ids in the wanted order
	 * @return Category[]
	 */
	public function reorder(array $ids): array {
		$position = 1;
		$byId = [];
		foreach ($this->mapper->findAll() as $category) {
			$byId[$category->getId()] = $category;
		}
		foreach ($ids as $id) {
			if (isset($byId[(int)$id])) {
				$byId[(int)$id]->setSortOrder($position++);
				$this->mapper->update($byId[(int)$id]);
				unset($byId[(int)$id]);
			}
		}
		// categories missing from the list keep their relative order at the end
		foreach ($byId as $category) {
			$category->setSortOrder($position++);
			$this->mapper->update($category);
		}
		$this->cache = null;
		return $this->findAll();
	}

	/** @throws NotFoundException */
	public function find(int $id): Category {
		try {
			return $this->mapper->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException($this->l->t('Category not found.'));
		}
	}

	/**
	 * @param list<array{key: string, label: string, type: string, options?: list<string>}> $currentFields
	 * @return array<string,mixed>
	 * @throws ValidationException
	 */
	public function validate(array $data, bool $full, array $currentFields = []): array {
		$errors = [];
		$clean = [];
		foreach (self::LIMITS as $field => $max) {
			if (!$full && !array_key_exists($field, $data)) {
				continue;
			}
			$value = $data[$field] ?? '';
			if (!is_scalar($value) && $value !== null) {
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
		if (array_key_exists('fields', $data)) {
			try {
				$clean['fieldList'] = $this->validateFields($data['fields'], $currentFields);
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
	 * Extra fields of a category: [{key?, label, type}]. Keys are stable
	 * identifiers (values on items refer to them): an existing key is kept,
	 * a new field gets one derived from its label.
	 *
	 * @param list<array{key: string, label: string, type: string, options?: list<string>}> $currentFields
	 * @return list<array{key: string, label: string, type: string, options?: list<string>}>
	 * @throws ValidationException
	 */
	public function validateFields(mixed $input, array $currentFields = []): array {
		if ($input === null || $input === '') {
			return [];
		}
		if (!is_array($input) || !array_is_list($input) || count($input) > self::MAX_FIELDS) {
			throw new ValidationException(['fields' => $this->l->t('At most %d fields.', [self::MAX_FIELDS])]);
		}
		$known = array_column($currentFields, 'key');
		$taken = [];
		$fields = [];
		foreach ($input as $field) {
			$label = is_array($field) && is_scalar($field['label'] ?? null) ? trim((string)$field['label']) : '';
			$type = is_array($field) ? ($field['type'] ?? 'text') : 'text';
			if ($label === '' || mb_strlen($label) > 100) {
				throw new ValidationException(['fields' => $this->l->t('Each field needs a name (at most 100 characters).')]);
			}
			if (!in_array($type, self::FIELD_TYPES, true)) {
				throw new ValidationException(['fields' => $this->l->t('Unknown field type.')]);
			}
			$key = is_array($field) && is_string($field['key'] ?? null) ? $field['key'] : '';
			if (!in_array($key, $known, true) || isset($taken[$key])) {
				$base = substr(self::slugify($label), 0, 36);
				$base = $base === 'category' ? 'field' : $base;
				$key = $base;
				for ($i = 2; isset($taken[$key]) || (in_array($key, $known, true) && !$this->sameField($key, $label, $currentFields)); $i++) {
					$key = $base . '_' . $i;
				}
			}
			$taken[$key] = true;
			$clean = ['key' => $key, 'label' => $label, 'type' => $type];
			if ($type === 'choice') {
				$clean['options'] = $this->validateOptions(is_array($field) ? ($field['options'] ?? null) : null);
			}
			$fields[] = $clean;
		}
		return $fields;
	}

	/**
	 * Options of a « list of choices » field: a list, or one option per line.
	 *
	 * @return list<string>
	 * @throws ValidationException
	 */
	private function validateOptions(mixed $input): array {
		if (is_string($input)) {
			$input = preg_split('/\r\n|\r|\n/', $input) ?: [];
		}
		$options = [];
		foreach (is_array($input) ? $input : [] as $option) {
			$option = is_scalar($option) ? trim((string)$option) : '';
			if ($option === '') {
				continue;
			}
			if (mb_strlen($option) > 100) {
				throw new ValidationException(['fields' => $this->l->t('Each choice has at most 100 characters.')]);
			}
			foreach ($options as $known) {
				if (mb_strtolower($known) === mb_strtolower($option)) {
					continue 2;
				}
			}
			$options[] = $option;
		}
		if ($options === [] || count($options) > self::MAX_OPTIONS) {
			throw new ValidationException(['fields' => $this->l->t('A list of choices needs between 1 and %d choices.', [self::MAX_OPTIONS])]);
		}
		return $options;
	}

	/** A new field whose label matches an existing field gets that field's key back. */
	private function sameField(string $key, string $label, array $currentFields): bool {
		foreach ($currentFields as $field) {
			if ($field['key'] === $key) {
				return mb_strtolower($field['label']) === mb_strtolower($label);
			}
		}
		return false;
	}

	/** Builds a stable identifier from the name: "Rollers & skates" -> "rollers_skates". */
	public static function slugify(string $name): string {
		$ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : false;
		$slug = strtolower(is_string($ascii) && $ascii !== '' ? $ascii : $name);
		$slug = trim((string)preg_replace('/[^a-z0-9]+/', '_', $slug), '_');
		$slug = substr($slug, 0, 24);
		return $slug === '' ? 'category' : $slug;
	}

	private function uniqueSlug(string $name): string {
		$base = self::slugify($name);
		$taken = array_map(static fn (Category $c) => $c->getSlug(), $this->mapper->findAll());
		$slug = $base;
		for ($i = 2; in_array($slug, $taken, true); $i++) {
			$slug = $base . '_' . $i;
		}
		return $slug;
	}

	private function apply(Category $category, array $clean): void {
		foreach ($clean as $field => $value) {
			if ($field === 'fieldList') {
				$category->setFieldList($value);
			} else {
				$category->{'set' . ucfirst($field)}($value);
			}
		}
	}
}
