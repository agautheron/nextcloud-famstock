<?php

declare(strict_types=1);

namespace OCA\FamStock\Service;

use OCA\FamStock\AppInfo\Application;
use OCP\IConfig;
use OCP\IGroupManager;

/**
 * The inventory is shared by every user of the instance, unless the admin
 * restricts it to one group:
 *   occ config:app:set famstock allowed_group --value=famille
 */
class AccessService {
	public function __construct(
		private IConfig $config,
		private IGroupManager $groupManager,
	) {
	}

	public function canAccess(?string $userId): bool {
		if ($userId === null || $userId === '') {
			return false;
		}
		$group = trim($this->config->getAppValue(Application::APP_ID, 'allowed_group', ''));
		if ($group === '') {
			return true;
		}
		return $this->groupManager->isInGroup($userId, $group)
			|| $this->groupManager->isAdmin($userId);
	}
}
