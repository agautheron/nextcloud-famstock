<?php

declare(strict_types=1);

namespace OCA\FamStock\Controller;

use OCA\FamStock\AppInfo\Application;
use OCA\FamStock\Service\AccessService;
use OCA\FamStock\Service\CategoryService;
use OCA\FamStock\Service\ImportService;
use OCA\FamStock\Service\ItemService;
use OCA\FamStock\Service\PhotoService;
use OCA\FamStock\Service\SpreadsheetReader;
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
use OCP\IL10N;
use OCP\IRequest;

/**
 * JSON API used by the web interface (session + CSRF token).
 * Mobile clients use the OCS API instead, see ApiV1Controller.
 */
class ItemApiController extends Controller {
	use ApiResponses;

	public const FIELDS = ['category', 'name', 'brand', 'owner', 'size', 'quantity',
		'location', 'state', 'purchaseDate', 'price', 'notes', 'extra', 'loans'];

	/** What any allowed user may set when creating a category (editing is for admins). */
	public const CATEGORY_FIELDS = ['name', 'icon', 'sizeLabel', 'sizeHint', 'fields'];

	public function __construct(
		IRequest $request,
		private ItemService $service,
		private CategoryService $categories,
		private PhotoService $photos,
		private AccessService $access,
		private SpreadsheetReader $reader,
		private ImportService $importer,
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
	public function createCategory(): Response {
		return $this->guarded(fn () => $this->categories->create($this->inputFields(self::CATEGORY_FIELDS)), Http::STATUS_CREATED);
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
		return $this->guarded(fn () => $this->service->update($id, $this->inputFields(self::FIELDS), $this->baseRevision(), (string)$this->userId));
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
		$fieldLabels = [];
		foreach ($this->categories->findAll() as $category) {
			$categoryNames[$category->getSlug()] = $category->getName();
			foreach ($category->getFieldList() as $field) {
				$fieldLabels[$category->getSlug()][$field['key']] = $field;
			}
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
			$this->l->t('Loan'), $this->l->t('Other information'),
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
				$this->loanText($item->getLoanList()),
				$this->extraText($item->getExtraMap(), $fieldLabels[$item->getCategory()] ?? []),
			], ';', '"', '\\');
		}
		rewind($out);
		$csv = (string)stream_get_contents($out);
		fclose($out);

		return new DataDownloadResponse($csv, 'famstock-' . date('Y-m-d') . '.csv', 'text/csv; charset=utf-8');
	}

	/**
	 * Step 1 of an import: reads the uploaded `file` and suggests a field
	 * for each column. Nothing is saved.
	 */
	#[NoAdminRequired]
	public function importRead(): Response {
		return $this->guarded(function () {
			$file = $this->request->getUploadedFile('file');
			if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
				|| !is_uploaded_file((string)$file['tmp_name'])) {
				$code = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
				throw new ValidationException(['file' => in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
					? $this->l->t('The file is too large.')
					: $this->l->t('No file received.')]);
			}
			$rows = $this->reader->read((string)$file['tmp_name'], (string)($file['name'] ?? ''));
			if (count($rows) < 2) {
				throw new ValidationException(['file' => $this->l->t('The file needs a header line and at least one item.')]);
			}
			$headers = array_shift($rows);
			$width = max(array_map('count', [$headers, ...$rows]));
			$headers = array_pad($headers, $width, '');
			$truncated = count($rows) > ImportService::MAX_ITEMS;
			return [
				'headers' => $headers,
				'rows' => array_slice($rows, 0, ImportService::MAX_ITEMS),
				'truncated' => $truncated,
				'mapping' => $this->importer->suggestMapping($headers),
				'targets' => $this->importer->targets(),
			];
		});
	}

	/**
	 * Step 2: checks the rows with the chosen mapping (dryRun) or adds
	 * the valid ones as new items.
	 */
	#[NoAdminRequired]
	public function import(array $rows = [], array $mapping = [], bool $dryRun = true): Response {
		return $this->guarded(fn () => $this->importer->import(
			array_values(array_filter($rows, 'is_array')),
			array_map(static fn ($target) => is_string($target) ? $target : '', array_values($mapping)),
			(string)$this->userId,
			$dryRun,
		));
	}

	/** @param list<array<string,mixed>> $loans */
	private function loanText(array $loans): string {
		$last = $loans === [] ? null : $loans[count($loans) - 1];
		if ($last === null) {
			return '';
		}
		$person = (string)($last['person'] ?? '');
		$borrowed = ($last['direction'] ?? '') === 'borrowed';
		if (($last['returned'] ?? null) !== null) {
			return $borrowed ? $this->l->t('Given back to %s', [$person]) : '';
		}
		$text = $borrowed ? $this->l->t('Borrowed from %s', [$person]) : $this->l->t('Lent to %s', [$person]);
		return ($last['due'] ?? null) ? $text . ' (' . $this->l->t('until %s', [(string)$last['due']]) . ')' : $text;
	}

	/**
	 * @param array<string,string> $values
	 * @param array<string,array{key: string, label: string, type: string, options?: list<string>}> $fields
	 */
	private function extraText(array $values, array $fields): string {
		$parts = [];
		foreach ($values as $key => $value) {
			$field = $fields[$key] ?? null;
			if ($field === null) {
				continue;
			}
			$parts[] = $field['label'] . ': ' . ($field['type'] === 'bool' ? $this->l->t('yes') : $value);
		}
		return implode(' | ', $parts);
	}
}
