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
		$this->apply($category, $this->validate($data, false));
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
	 * @return array<string,string>
	 * @throws ValidationException
	 */
	public function validate(array $data, bool $full): array {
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
		if ($errors !== []) {
			throw new ValidationException($errors);
		}
		return $clean;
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
			$category->{'set' . ucfirst($field)}($value);
		}
	}
}
