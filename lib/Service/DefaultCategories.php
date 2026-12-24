<?php

declare(strict_types=1);

namespace OCA\FamStock\Service;

use OCA\FamStock\AppInfo\Application;
use OCA\FamStock\Db\Category;
use OCA\FamStock\Db\CategoryMapper;
use OCP\IConfig;
use OCP\IL10N;
use OCP\L10N\IFactory;

/**
 * Creates the starter categories, named in the instance's default
 * language. Their slugs match the categories of Stock 1.0.
 * Since 1.3 there is also « Other » (protected, receives imported items of
 * unknown categories) and shoes have « Type » and « Season » choice lists.
 * Since 1.4 there is « Books », whose « Type » list holds the kinds of books.
 */
class DefaultCategories {
	/** Raised each time a version brings new defaults to existing instances. */
	private const VERSION = 3;

	public function __construct(
		private CategoryMapper $mapper,
		private IFactory $l10nFactory,
		private IConfig $config,
	) {
	}

	/**
	 * Seeds once per instance: categories the admin deletes later are not
	 * re-created by an upgrade.
	 *
	 * @return int number of categories created
	 */
	public function seedOnce(): int {
		if ($this->config->getAppValue(Application::APP_ID, 'categories_seeded', '') === 'yes') {
			return 0;
		}
		$created = $this->mapper->findAll() === [] ? $this->seed() : 0;
		$this->config->setAppValue(Application::APP_ID, 'categories_seeded', 'yes');
		return $created;
	}

	/**
	 * Adds to existing instances, once, what each version brings:
	 * - 1.3: the « Other » category, and the shoes' choice fields;
	 * - 1.4: the type of book, on the book category people already created,
	 *   or on a new one if there is none.
	 * A field is only added if its key is still free.
	 *
	 * @return string[] what was added, for the upgrade log
	 */
	public function upgradeOnce(): array {
		$version = (int)$this->config->getAppValue(Application::APP_ID, 'defaults_version', '0');
		if ($version >= self::VERSION) {
			return [];
		}
		$l = $this->l10n();
		$added = [];
		$categories = $this->mapper->findAll();
		$bySlug = [];
		$maxOrder = 0;
		foreach ($categories as $category) {
			$bySlug[$category->getSlug()] = $category;
			$maxOrder = max($maxOrder, $category->getSortOrder());
		}
		if ($version < 2) {
			if (!isset($bySlug[Category::OTHER])) {
				$this->mapper->insert($this->other($l, ++$maxOrder));
				$added[] = 'other';
			}
			if (isset($bySlug['shoes']) && $this->addMissingFields($bySlug['shoes'], $this->shoeFields($l))) {
				$added[] = 'shoes fields';
			}
		}
		$books = $this->findBooks($categories);
		if ($books === null) {
			$this->mapper->insert($this->books($l, $maxOrder + 1));
			$added[] = 'books';
		} elseif ($this->addMissingFields($books, $this->bookFields($l))) {
			$added[] = 'books fields';
		}
		$this->config->setAppValue(Application::APP_ID, 'defaults_version', (string)self::VERSION);
		return $added;
	}

	/**
	 * @param list<array{key: string, label: string, type: string, options: list<string>}> $wanted
	 * @return bool whether something was added
	 */
	private function addMissingFields(Category $category, array $wanted): bool {
		$fields = $category->getFieldList();
		$keys = array_column($fields, 'key');
		$new = array_values(array_filter($wanted, static fn (array $f) => !in_array($f['key'], $keys, true)));
		if ($new === []) {
			return false;
		}
		$category->setFieldList(array_merge($fields, $new));
		$this->mapper->update($category);
		return true;
	}

	/**
	 * The book category people created themselves before 1.4: « Livres » or
	 * « Books » if there is one, else a name that starts so (« Livres & BD »).
	 *
	 * @param Category[] $categories
	 */
	private function findBooks(array $categories): ?Category {
		foreach (['/^(book|livre)s?$/', '/^(book|livre)s?_/'] as $pattern) {
			foreach ($categories as $category) {
				if (preg_match($pattern, $category->getSlug()) === 1
					|| preg_match($pattern, CategoryService::slugify($category->getName())) === 1) {
					return $category;
				}
			}
		}
		return null;
	}

	/** @return list<array{key: string, label: string, type: string, options: list<string>}> */
	private function bookFields(IL10N $l): array {
		return [
			['key' => 'type', 'label' => $l->t('Type'), 'type' => 'choice',
				'options' => [$l->t('Novel'), $l->t('Paperback'), $l->t('Graphic novel'), $l->t('Comic book'),
					$l->t('Manga'), $l->t('Children\'s book'), $l->t('Non-fiction')]],
		];
	}

	private function books(IL10N $l, int $sortOrder): Category {
		$category = new Category();
		$category->setSlug('books');
		$category->setName($l->t('Books'));
		$category->setIcon('📚');
		$category->setSizeLabel($l->t('Volume'));
		$category->setSizeHint($l->t('e.g. 3'));
		$category->setSortOrder($sortOrder);
		$category->setFieldList($this->bookFields($l));
		return $category;
	}

	/** @return list<array{key: string, label: string, type: string, options: list<string>}> */
	private function shoeFields(IL10N $l): array {
		return [
			['key' => 'type', 'label' => $l->t('Type'), 'type' => 'choice',
				'options' => [$l->t('Sport'), $l->t('City'), $l->t('Hiking'), $l->t('Beach')]],
			['key' => 'season', 'label' => $l->t('Season'), 'type' => 'choice',
				'options' => [$l->t('Summer'), $l->t('Winter'), $l->t('Mid-season'), $l->t('All seasons')]],
		];
	}

	private function other(IL10N $l, int $sortOrder): Category {
		$category = new Category();
		$category->setSlug(Category::OTHER);
		$category->setName($l->t('Other'));
		$category->setIcon('📦');
		$category->setSizeLabel($l->t('Size'));
		$category->setSizeHint('');
		$category->setSortOrder($sortOrder);
		return $category;
	}

	private function l10n(): IL10N {
		$lang = $this->config->getSystemValueString('default_language', 'en');
		return $this->l10nFactory->get(Application::APP_ID, $lang === '' ? 'en' : $lang);
	}

	private function seed(): int {
		$l = $this->l10n();

		$defaults = [
			['shoes', $l->t('Shoes'), '👟', $l->t('EU size'), $l->t('e.g. 38')],
			['bike', $l->t('Bikes'), '🚲', $l->t('Size (frame / wheels)'), $l->t('e.g. M, 24", 52 cm')],
			['ski', $l->t('Skis'), '🎿', $l->t('Length (cm)'), $l->t('e.g. 150')],
			['ski_boots', $l->t('Ski boots'), '🥾', $l->t('Mondopoint / size'), $l->t('e.g. 24.5')],
		];
		foreach ($defaults as $i => [$slug, $name, $icon, $sizeLabel, $sizeHint]) {
			$category = new Category();
			$category->setSlug($slug);
			$category->setName($name);
			$category->setIcon($icon);
			$category->setSizeLabel($sizeLabel);
			$category->setSizeHint($sizeHint);
			$category->setSortOrder($i + 1);
			if ($slug === 'shoes') {
				$category->setFieldList($this->shoeFields($l));
			}
			$this->mapper->insert($category);
		}
		$this->mapper->insert($this->books($l, count($defaults) + 1));
		$this->mapper->insert($this->other($l, count($defaults) + 2));
		// nothing left for upgradeOnce() to add
		$this->config->setAppValue(Application::APP_ID, 'defaults_version', (string)self::VERSION);
		return count($defaults) + 2;
	}
}
