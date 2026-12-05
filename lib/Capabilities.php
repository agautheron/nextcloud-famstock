<?php

declare(strict_types=1);

namespace OCA\FamStock;

use OCA\FamStock\AppInfo\Application;
use OCA\FamStock\Service\AccessService;
use OCP\App\IAppManager;
use OCP\Capabilities\ICapability;
use OCP\IUserSession;

/**
 * Lets clients detect the app: GET /ocs/v2.php/cloud/capabilities
 * -> famstock: {version, apiVersion, access}
 */
class Capabilities implements ICapability {
	public const API_VERSION = 1;

	public function __construct(
		private IAppManager $appManager,
		private AccessService $access,
		private IUserSession $userSession,
	) {
	}

	/** @return array{famstock: array{version: string, apiVersion: int, access: bool}} */
	public function getCapabilities(): array {
		return [
			Application::APP_ID => [
				'version' => $this->appManager->getAppVersion(Application::APP_ID),
				'apiVersion' => self::API_VERSION,
				'access' => $this->access->canAccess($this->userSession->getUser()?->getUID()),
			],
		];
	}
}
