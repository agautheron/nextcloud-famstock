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
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Util;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private AccessService $access,
		private IURLGenerator $urlGenerator,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		if (!$this->access->canAccess($this->userId)) {
			$response = new TemplateResponse(Application::APP_ID, 'forbidden');
			$response->setStatus(Http::STATUS_FORBIDDEN);
			return $response;
		}

		Util::addStyle(Application::APP_ID, 'famstock');
		Util::addScript(Application::APP_ID, 'famstock');

		return new TemplateResponse(Application::APP_ID, 'main', [
			'apiBase' => $this->urlGenerator->linkToRoute('famstock.item_api.index'),
		]);
	}
}
