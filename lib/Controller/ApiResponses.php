<?php

declare(strict_types=1);

namespace OCA\FamStock\Controller;

use OCA\FamStock\Service\ConflictException;
use OCA\FamStock\Service\NotFoundException;
use OCA\FamStock\Service\ValidationException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Response;

/**
 * Shared access check and error mapping for the web and OCS controllers.
 *
 * 400 validation error {message, errors}, 403 no access, 404 not found,
 * 409 concurrent modification {message, current}.
 */
trait ApiResponses {
	abstract protected function reply(mixed $data, int $status): Response;

	abstract protected function hasAccess(): bool;

	abstract protected function accessDeniedMessage(): string;

	/**
	 * @param callable(): mixed $action
	 */
	protected function guarded(callable $action, int $status = Http::STATUS_OK): Response {
		if (!$this->hasAccess()) {
			return $this->reply(['message' => $this->accessDeniedMessage()], Http::STATUS_FORBIDDEN);
		}
		try {
			return $this->reply($action(), $status);
		} catch (ValidationException $e) {
			return $this->reply(['message' => $e->getMessage(), 'errors' => $e->getErrors()], Http::STATUS_BAD_REQUEST);
		} catch (NotFoundException $e) {
			return $this->reply(['message' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ConflictException $e) {
			return $this->reply(['message' => $e->getMessage(), 'current' => $e->getCurrent()], Http::STATUS_CONFLICT);
		}
	}

	/**
	 * Raw bytes of the uploaded `photo` field.
	 *
	 * @throws ValidationException
	 */
	protected function uploadedPhoto(string $tooLarge, string $missing): string {
		$file = $this->request->getUploadedFile('photo');
		if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
			|| !is_uploaded_file((string)$file['tmp_name'])) {
			$code = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
			throw new ValidationException(['photo' => in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? $tooLarge : $missing]);
		}
		return (string)file_get_contents((string)$file['tmp_name']);
	}

	/** @return int|null revision the client based its change on */
	protected function baseRevision(): ?int {
		$value = $this->request->getParam('baseRevision');
		return is_numeric($value) ? (int)$value : null;
	}

	/**
	 * @param string[] $fields
	 * @return array<string,mixed>
	 */
	protected function inputFields(array $fields): array {
		$params = $this->request->getParams();
		$data = [];
		foreach ($fields as $field) {
			if (array_key_exists($field, $params)) {
				$data[$field] = $params[$field];
			}
		}
		return $data;
	}
}
