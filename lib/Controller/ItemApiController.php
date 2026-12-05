<?php

declare(strict_types=1);

namespace OCA\FamStock\Controller;

use OCA\FamStock\AppInfo\Application;
use OCA\FamStock\Db\Item;
use OCA\FamStock\Service\AccessService;
use OCA\FamStock\Service\ItemService;
use OCA\FamStock\Service\NotFoundException;
use OCA\FamStock\Service\PhotoService;
use OCA\FamStock\Service\ValidationException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\FileDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\Files\NotFoundException as FileNotFoundException;
use OCP\IRequest;

class ItemApiController extends Controller {
	/** Writable fields accepted from the client. */
	private const FIELDS = ['category', 'name', 'brand', 'owner', 'size', 'quantity',
		'location', 'state', 'purchaseDate', 'price', 'notes'];

	public function __construct(
		IRequest $request,
		private ItemService $service,
		private PhotoService $photos,
		private AccessService $access,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function index(string $category = ''): JSONResponse {
		return $this->run(fn () => $this->service->findAll($category));
	}

	#[NoAdminRequired]
	public function show(int $id): JSONResponse {
		return $this->run(fn () => $this->service->find($id));
	}

	#[NoAdminRequired]
	public function create(): JSONResponse {
		return $this->run(
			fn () => $this->service->create($this->input(), (string)$this->userId),
			Http::STATUS_CREATED,
		);
	}

	#[NoAdminRequired]
	public function update(int $id): JSONResponse {
		return $this->run(fn () => $this->service->update($id, $this->input()));
	}

	#[NoAdminRequired]
	public function destroy(int $id): JSONResponse {
		return $this->run(fn () => $this->service->delete($id));
	}

	#[NoAdminRequired]
	public function uploadPhoto(int $id): JSONResponse {
		return $this->run(function () use ($id) {
			$file = $this->request->getUploadedFile('photo');
			if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
				|| !is_uploaded_file((string)$file['tmp_name'])) {
				$code = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
				$message = in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
					? 'Photo trop lourde pour le serveur.'
					: 'Aucune photo reçue.';
				throw new ValidationException(['photo' => $message]);
			}
			return $this->service->setPhoto($id, (string)file_get_contents((string)$file['tmp_name']));
		});
	}

	#[NoAdminRequired]
	public function deletePhoto(int $id): JSONResponse {
		return $this->run(fn () => $this->service->removePhoto($id));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function photo(int $id, string $size = 'full'): Response {
		if (!$this->access->canAccess($this->userId)) {
			return new JSONResponse(['message' => 'Accès refusé.'], Http::STATUS_FORBIDDEN);
		}
		try {
			$file = $this->photos->get($id, $size === 'thumb');
		} catch (FileNotFoundException) {
			return new JSONResponse(['message' => 'Pas de photo.'], Http::STATUS_NOT_FOUND);
		}
		$response = new FileDisplayResponse($file, Http::STATUS_OK, ['Content-Type' => 'image/jpeg']);
		$response->cacheFor(7 * 24 * 3600);
		return $response;
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function export(): Response {
		if (!$this->access->canAccess($this->userId)) {
			return new JSONResponse(['message' => 'Accès refusé.'], Http::STATUS_FORBIDDEN);
		}
		$labels = ['shoes' => 'Chaussures', 'bike' => 'Vélo', 'ski' => 'Skis', 'ski_boots' => 'Chaussures de ski'];
		$states = ['new' => 'Neuf', 'good' => 'Bon', 'used' => 'Usé', 'worn' => 'Très usé', 'to_give' => 'À donner / vendre'];

		$out = fopen('php://temp', 'r+b');
		fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for spreadsheet software
		fputcsv($out, ['Catégorie', 'Nom', 'Marque', 'Propriétaire', 'Taille', 'Quantité',
			'Emplacement', 'État', 'Date d\'achat', 'Prix', 'Notes'], ';', '"', '\\');
		foreach ($this->service->findAll() as $item) {
			fputcsv($out, [
				$labels[$item->getCategory()] ?? $item->getCategory(),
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

	/** @return array<string,mixed> */
	private function input(): array {
		$data = [];
		foreach (self::FIELDS as $field) {
			$value = $this->request->getParam($field, null);
			if ($value !== null || array_key_exists($field, $this->request->getParams())) {
				$data[$field] = $value;
			}
		}
		return $data;
	}

	/**
	 * @param callable(): (Item|Item[]) $action
	 */
	private function run(callable $action, int $status = Http::STATUS_OK): JSONResponse {
		if (!$this->access->canAccess($this->userId)) {
			return new JSONResponse(['message' => 'Accès refusé.'], Http::STATUS_FORBIDDEN);
		}
		try {
			return new JSONResponse($action(), $status);
		} catch (ValidationException $e) {
			return new JSONResponse(['message' => $e->getMessage(), 'errors' => $e->getErrors()], Http::STATUS_BAD_REQUEST);
		} catch (NotFoundException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}
}
