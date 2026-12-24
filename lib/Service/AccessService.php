<?php

declare(strict_types=1);

namespace OCA\FamStock\Service;

use OCA\FamStock\AppInfo\Application;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IL10N;

/**
 * The inventory is shared by every user of the instance, unless the admin
 * restricts it to one group (Administration settings > Stock, or
 * `occ config:app:set famstock allowed_group --value=family`).
 */
class AccessService {
	public function __construct(
		private IConfig $config,
		private IGroupManager $groupManager,
		private IL10N $l,
	) {
	}

	public function getAllowedGroup(): string {
		return trim($this->config->getAppValue(Application::APP_ID, 'allowed_group', ''));
	}

	/** @throws ValidationException */
	public function setAllowedGroup(string $group): void {
		$group = trim($group);
		if ($group !== '' && !$this->groupManager->groupExists($group)) {
			throw new ValidationException(['allowedGroup' => $this->l->t('Unknown group.')]);
		}
		if ($group === '') {
			$this->config->deleteAppValue(Application::APP_ID, 'allowed_group');
		} else {
			$this->config->setAppValue(Application::APP_ID, 'allowed_group', $group);
		}
	}

	public function isAdmin(?string $userId): bool {
		return $userId !== null && $userId !== '' && $this->groupManager->isAdmin($userId);
	}

	public function canAccess(?string $userId): bool {
		if ($userId === null || $userId === '') {
			return false;
		}
		$group = $this->getAllowedGroup();
		if ($group === '') {
			return true;
		}
		return $this->groupManager->isInGroup($userId, $group)
			|| $this->groupManager->isAdmin($userId);
	}
}
