<?php

declare(strict_types=1);

namespace OCA\FamStock\Controller;

use OCA\FamStock\AppInfo\Application;
use OCA\FamStock\Service\AccessService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Util;

class PageController extends Controller {
	/** Placeholder id used to build item URLs client side. */
	private const ID_PLACEHOLDER = 987654321;

	public function __construct(
		IRequest $request,
		private AccessService $access,
		private IURLGenerator $urlGenerator,
		private IGroupManager $groupManager,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		return $this->render(null);
	}

	/** Target of the QR labels: opens the app on one item. */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function item(int $id): TemplateResponse {
		return $this->render($id);
	}

	private function render(?int $openItem): TemplateResponse {
		Util::addTranslations(Application::APP_ID);
		if (!$this->access->canAccess($this->userId)) {
			$response = new TemplateResponse(Application::APP_ID, 'forbidden');
			$response->setStatus(Http::STATUS_FORBIDDEN);
			return $response;
		}

		Util::addStyle(Application::APP_ID, 'famstock');
		Util::addScript(Application::APP_ID, 'vendor/qrcode');
		Util::addScript(Application::APP_ID, 'famstock');

		return new TemplateResponse(Application::APP_ID, 'main', [
			'apiBase' => $this->urlGenerator->linkToRoute('famstock.item_api.index'),
			'categoriesUrl' => $this->urlGenerator->linkToRoute('famstock.item_api.categories'),
			'itemUrlTemplate' => str_replace(
				(string)self::ID_PLACEHOLDER,
				'{id}',
				$this->urlGenerator->linkToRouteAbsolute('famstock.page.item', ['id' => self::ID_PLACEHOLDER]),
			),
			'openItem' => $openItem,
			'isAdmin' => $this->userId !== null && $this->groupManager->isAdmin($this->userId),
			'adminUrl' => $this->urlGenerator->linkToRoute('settings.AdminSettings.index', ['section' => Application::APP_ID]),
		]);
	}
}
