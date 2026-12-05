<?php

declare(strict_types=1);

namespace OCA\FamStock\Settings;

use OCA\FamStock\AppInfo\Application;
use OCA\FamStock\Service\AccessService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\Settings\ISettings;
use OCP\Util;

/** Administration settings > FamStock: categories and access group. */
class Admin implements ISettings {
	public function __construct(
		private AccessService $access,
		private IGroupManager $groupManager,
		private IURLGenerator $urlGenerator,
	) {
	}

	public function getForm(): TemplateResponse {
		Util::addTranslations(Application::APP_ID);
		Util::addStyle(Application::APP_ID, 'famstock-admin');
		Util::addScript(Application::APP_ID, 'famstock-admin');

		$groups = array_map(
			static fn (IGroup $g) => ['id' => $g->getGID(), 'name' => $g->getDisplayName()],
			$this->groupManager->search(''),
		);
		usort($groups, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

		return new TemplateResponse(Application::APP_ID, 'admin', [
			'adminBase' => $this->urlGenerator->linkToRoute('famstock.admin.categories'),
			'groupUrl' => $this->urlGenerator->linkToRoute('famstock.admin.setAllowedGroup'),
			'groups' => $groups,
			'allowedGroup' => $this->access->getAllowedGroup(),
		]);
	}

	public function getSection(): string {
		return Application::APP_ID;
	}

	public function getPriority(): int {
		return 10;
	}
}
