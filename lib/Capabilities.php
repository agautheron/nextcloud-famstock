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
 * -> famstock: {version, apiVersion, features, access}
 */
class Capabilities implements ICapability {
	public const API_VERSION = 1;

	/**
	 * Optional parts of the API, so clients can hide what an older server would drop:
	 * category creation by users, extra fields per category, loans (all since 1.2).
	 */
	public const FEATURES = ['create-categories', 'fields', 'loans', 'choice-fields'];

	public function __construct(
		private IAppManager $appManager,
		private AccessService $access,
		private IUserSession $userSession,
	) {
	}

	/** @return array{famstock: array{version: string, apiVersion: int, features: list<string>, access: bool}} */
	public function getCapabilities(): array {
		return [
			Application::APP_ID => [
				'version' => $this->appManager->getAppVersion(Application::APP_ID),
				'apiVersion' => self::API_VERSION,
				'features' => self::FEATURES,
				'access' => $this->access->canAccess($this->userSession->getUser()?->getUID()),
			],
		];
	}
}
