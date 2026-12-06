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
 */
class DefaultCategories {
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
	 * Adds what 1.3 brings to existing instances, once: the « Other »
	 * category, and the shoes' choice fields if their keys are still free.
	 *
	 * @return string[] what was added, for the upgrade log
	 */
	public function upgradeOnce(): array {
		if ((int)$this->config->getAppValue(Application::APP_ID, 'defaults_version', '0') >= 2) {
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
		if (!isset($bySlug[Category::OTHER])) {
			$this->mapper->insert($this->other($l, $maxOrder + 1));
			$added[] = 'other';
		}
		if (isset($bySlug['shoes'])) {
			$shoes = $bySlug['shoes'];
			$fields = $shoes->getFieldList();
			$keys = array_column($fields, 'key');
			$new = array_values(array_filter($this->shoeFields($l), static fn (array $f) => !in_array($f['key'], $keys, true)));
			if ($new !== []) {
				$shoes->setFieldList(array_merge($fields, $new));
				$this->mapper->update($shoes);
				$added[] = 'shoes fields';
			}
		}
		$this->config->setAppValue(Application::APP_ID, 'defaults_version', '2');
		return $added;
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
		$this->mapper->insert($this->other($l, count($defaults) + 1));
		// nothing left for upgradeOnce() to add
		$this->config->setAppValue(Application::APP_ID, 'defaults_version', '2');
		return count($defaults) + 1;
	}
}
