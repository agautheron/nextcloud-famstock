<?php

declare(strict_types=1);

namespace OCA\FamStock\Controller;

use OCA\FamStock\AppInfo\Application;
use OCA\FamStock\Service\AccessService;
use OCA\FamStock\Service\CategoryService;
use OCA\FamStock\Service\ItemService;
use OCA\FamStock\Service\PhotoService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\FileDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\Files\NotFoundException as FileNotFoundException;
use OCP\IL10N;
use OCP\IRequest;

/**
 * JSON API used by the web interface (session + CSRF token).
 * Mobile clients use the OCS API instead, see ApiV1Controller.
 */
class ItemApiController extends Controller {
	use ApiResponses;

	public const FIELDS = ['category', 'name', 'brand', 'owner', 'size', 'quantity',
		'location', 'state', 'purchaseDate', 'price', 'notes'];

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
		return new JSONResponse($data, $status);
	}

	protected function hasAccess(): bool {
		return $this->access->canAccess($this->userId);
	}

	protected function accessDeniedMessage(): string {
		return $this->l->t('Access denied.');
	}

	#[NoAdminRequired]
	public function categories(): Response {
		return $this->guarded(fn () => $this->categories->findAll());
	}

	#[NoAdminRequired]
	public function index(string $category = ''): Response {
		return $this->guarded(fn () => $this->service->findAll($category));
	}

	#[NoAdminRequired]
	public function show(int $id): Response {
		return $this->guarded(fn () => $this->service->find($id));
	}

	#[NoAdminRequired]
	public function create(): Response {
		return $this->guarded(
			fn () => $this->service->create($this->inputFields(self::FIELDS), (string)$this->userId),
			Http::STATUS_CREATED,
		);
	}

	#[NoAdminRequired]
	public function update(int $id): Response {
		return $this->guarded(fn () => $this->service->update($id, $this->inputFields(self::FIELDS), $this->baseRevision()));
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

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function photo(int $id, string $size = 'full'): Response {
		if (!$this->hasAccess()) {
			return new JSONResponse(['message' => $this->accessDeniedMessage()], Http::STATUS_FORBIDDEN);
		}
		try {
			$file = $this->photos->get($id, $size === 'thumb');
		} catch (FileNotFoundException) {
			return new JSONResponse(['message' => $this->l->t('No picture.')], Http::STATUS_NOT_FOUND);
		}
		$response = new FileDisplayResponse($file, Http::STATUS_OK, ['Content-Type' => 'image/jpeg']);
		$response->cacheFor(7 * 24 * 3600);
		return $response;
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function export(): Response {
		if (!$this->hasAccess()) {
			return new JSONResponse(['message' => $this->accessDeniedMessage()], Http::STATUS_FORBIDDEN);
		}
		$categoryNames = [];
		foreach ($this->categories->findAll() as $category) {
			$categoryNames[$category->getSlug()] = $category->getName();
		}
		$states = [
			'new' => $this->l->t('New'),
			'good' => $this->l->t('Good'),
			'used' => $this->l->t('Used'),
			'worn' => $this->l->t('Worn out'),
			'to_give' => $this->l->t('To give away / sell'),
		];

		$out = fopen('php://temp', 'r+b');
		fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for spreadsheet software
		fputcsv($out, [
			$this->l->t('Category'), $this->l->t('Name'), $this->l->t('Brand'), $this->l->t('Owner'),
			$this->l->t('Size'), $this->l->t('Quantity'), $this->l->t('Location'), $this->l->t('Condition'),
			$this->l->t('Purchase date'), $this->l->t('Price'), $this->l->t('Notes'),
		], ';', '"', '\\');
		foreach ($this->service->findAll() as $item) {
			fputcsv($out, [
				$categoryNames[$item->getCategory()] ?? $item->getCategory(),
				$item->getName(), $item->getBrand(), $item->getOwner(), $item->getSize(),
				$item->getQuantity(), $item->getLocation(),
				$states[$item->getState()] ?? $item->getState(),
				$item->getPurchaseDate() ?? '',
				$item->getPrice() === null ? '' : number_format((float)$item->getPrice(), 2, ',', ''),
				$item->getNotes(),
			], ';', '"', '\\');
		}
		rewind($out);
		$csv = (string)stream_get_contents($out);
		fclose($out);

		return new DataDownloadResponse($csv, 'famstock-' . date('Y-m-d') . '.csv', 'text/csv; charset=utf-8');
	}
}
