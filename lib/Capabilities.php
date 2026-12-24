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

	/** Changing categories over OCS (since 1.4), only announced to administrators. */
	public const EDIT_CATEGORIES = 'edit-categories';

	public function __construct(
		private IAppManager $appManager,
		private AccessService $access,
		private IUserSession $userSession,
	) {
	}

	/** @return list<string> */
	public static function featuresFor(bool $admin): array {
		return $admin ? [...self::FEATURES, self::EDIT_CATEGORIES] : self::FEATURES;
	}

	/** @return array{famstock: array{version: string, apiVersion: int, features: list<string>, access: bool}} */
	public function getCapabilities(): array {
		$userId = $this->userSession->getUser()?->getUID();
		return [
			Application::APP_ID => [
				'version' => $this->appManager->getAppVersion(Application::APP_ID),
				'apiVersion' => self::API_VERSION,
				'features' => self::featuresFor($this->access->isAdmin($userId)),
				'access' => $this->access->canAccess($userId),
			],
		];
	}
}
