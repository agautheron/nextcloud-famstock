<?php

declare(strict_types=1);

namespace OCA\FamStock\Controller;

use OCA\FamStock\AppInfo\Application;
use OCA\FamStock\Capabilities;
use OCA\FamStock\Service\AccessService;
use OCA\FamStock\Service\CategoryService;
use OCA\FamStock\Service\ItemService;
use OCA\FamStock\Service\PhotoService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\FileDisplayResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\OCSController;
use OCP\Files\NotFoundException as FileNotFoundException;
use OCP\IL10N;
use OCP\IRequest;

/**
 * OCS API for mobile clients: /ocs/v2.php/apps/famstock/api/v1/...
 * Authenticate with an app password (Login Flow v2) and send the
 * `OCS-APIRequest: true` header. Add `?format=json` for JSON responses.
 */
class ApiV1Controller extends OCSController {
	use ApiResponses;

	public function __construct(
		IRequest $request,
		private ItemService $service,
		private CategoryService $categories,
		private PhotoService $photos,
		private AccessService $access,
		private IL10N $l,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	protected function reply(mixed $data, int $status): Response {
		return new DataResponse($data, $status);
	}

	protected function hasAccess(): bool {
		return $this->access->canAccess($this->userId);
	}

	protected function accessDeniedMessage(): string {
		return $this->l->t('Access denied.');
	}

	/** Categories, in display order. */
	#[NoAdminRequired]
	public function categories(): Response {
		return $this->guarded(fn () => $this->categories->findAll());
	}

	/** Any allowed user can add a category (renaming, ordering, deleting: admins). */
	#[NoAdminRequired]
	public function createCategory(): Response {
		return $this->guarded(
			fn () => $this->categories->create($this->inputFields(ItemApiController::CATEGORY_FIELDS)),
			Http::STATUS_CREATED,
		);
	}

	/**
	 * Changes a category, e.g. its lists of choices. Administrators only:
	 * no NoAdminRequired attribute, so Nextcloud rejects everyone else.
	 */
	public function updateCategory(int $id): Response {
		return $this->guarded(fn () => $this->categories->update($id, $this->inputFields(ItemApiController::CATEGORY_FIELDS)));
	}

	/**
	 * Full inventory, or only what changed since a previous `serverTime`.
	 * Always includes the categories and the API features, so one call is enough to sync.
	 */
	#[NoAdminRequired]
	public function items(?int $since = null): Response {
		return $this->guarded(fn () => $this->service->changesSince($since)
			+ ['categories' => $this->categories->findAll(), 'features' => Capabilities::featuresFor($this->access->isAdmin($this->userId))]);
	}

	#[NoAdminRequired]
	public function show(int $id): Response {
		return $this->guarded(fn () => $this->service->find($id));
	}

	#[NoAdminRequired]
	public function create(): Response {
		return $this->guarded(
			fn () => $this->service->create($this->inputFields(ItemApiController::FIELDS), (string)$this->userId),
			Http::STATUS_CREATED,
		);
	}

	/** Send `baseRevision` to get a 409 instead of overwriting a concurrent change. */
	#[NoAdminRequired]
	public function update(int $id): Response {
		return $this->guarded(fn () => $this->service->update($id, $this->inputFields(ItemApiController::FIELDS), $this->baseRevision(), (string)$this->userId));
	}

	#[NoAdminRequired]
	public function destroy(int $id): Response {
		return $this->guarded(fn () => $this->service->delete($id, $this->baseRevision()));
	}

	#[NoAdminRequired]
	public function uploadPhoto(int $id): Response {
		return $this->guarded(fn () => $this->service->setPhoto($id, $this->uploadedPhoto(
			$this->l->t('The picture is too large for the server.'),
			$this->l->t('No picture received.'),
		)));
	}

	#[NoAdminRequired]
	public function deletePhoto(int $id): Response {
		return $this->guarded(fn () => $this->service->removePhoto($id));
	}

	/** JPEG picture: `size=full` (1600 px) or `size=thumb` (400 px). */
	#[NoAdminRequired]
	public function photo(int $id, string $size = 'full'): Response {
		if (!$this->hasAccess()) {
			return new DataResponse(['message' => $this->accessDeniedMessage()], Http::STATUS_FORBIDDEN);
		}
		try {
			$file = $this->photos->get($id, $size === 'thumb');
		} catch (FileNotFoundException) {
			return new DataResponse(['message' => $this->l->t('No picture.')], Http::STATUS_NOT_FOUND);
		}
		$response = new FileDisplayResponse($file, Http::STATUS_OK, ['Content-Type' => 'image/jpeg']);
		$response->cacheFor(7 * 24 * 3600);
		return $response;
	}
}
