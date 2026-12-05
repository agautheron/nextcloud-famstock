<?php

declare(strict_types=1);

namespace OCA\FamStock\Controller;

use OCA\FamStock\AppInfo\Application;
use OCA\FamStock\Service\AccessService;
use OCA\FamStock\Service\CategoryService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Category management and access settings. Admin only: no NoAdminRequired
 * attribute, so Nextcloud rejects every non-admin request.
 */
class AdminController extends Controller {
	use ApiResponses;

	private const FIELDS = ['name', 'icon', 'sizeLabel', 'sizeHint', 'fields'];

	public function __construct(
		IRequest $request,
		private CategoryService $categories,
		private AccessService $access,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	protected function reply(mixed $data, int $status): Response {
		return new JSONResponse($data, $status);
	}

	protected function hasAccess(): bool {
		return true; // the framework already enforced admin rights
	}

	protected function accessDeniedMessage(): string {
		return $this->l->t('Access denied.');
	}

	public function categories(): Response {
		return $this->guarded(fn () => $this->categories->findAll());
	}

	public function createCategory(): Response {
		return $this->guarded(fn () => $this->categories->create($this->inputFields(self::FIELDS)), Http::STATUS_CREATED);
	}

	public function updateCategory(int $id): Response {
		return $this->guarded(fn () => $this->categories->update($id, $this->inputFields(self::FIELDS)));
	}

	public function deleteCategory(int $id): Response {
		return $this->guarded(fn () => $this->categories->delete($id));
	}

	/** @param int[] $ids */
	public function reorderCategories(array $ids = []): Response {
		return $this->guarded(fn () => $this->categories->reorder($ids));
	}

	public function setAllowedGroup(string $group = ''): Response {
		return $this->guarded(function () use ($group) {
			$this->access->setAllowedGroup($group);
			return ['allowedGroup' => $this->access->getAllowedGroup()];
		});
	}
}
