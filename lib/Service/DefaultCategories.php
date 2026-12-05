<?php

declare(strict_types=1);

namespace OCA\FamStock\Service;

use OCA\FamStock\AppInfo\Application;
use OCA\FamStock\Db\Category;
use OCA\FamStock\Db\CategoryMapper;
use OCP\IConfig;
use OCP\L10N\IFactory;

/**
 * Creates the four starter categories, named in the instance's default
 * language. Their slugs match the categories of FamStock 1.0.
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

	private function seed(): int {
		$lang = $this->config->getSystemValueString('default_language', 'en');
		$l = $this->l10nFactory->get(Application::APP_ID, $lang === '' ? 'en' : $lang);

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
			$this->mapper->insert($category);
		}
		return count($defaults);
	}
}
