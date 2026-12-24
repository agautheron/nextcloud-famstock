<?php

declare(strict_types=1);

namespace OCA\FamStock\Tests\Unit\Service;

use OCA\FamStock\Capabilities;
use OCA\FamStock\Service\AccessService;
use OCA\FamStock\Service\ValidationException;
use OCA\FamStock\Tests\Unit\Helpers;
use OCP\IConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

class AccessServiceTest extends TestCase {
	use Helpers;

	private function service(string $group, bool $inGroup = false, bool $admin = false): AccessService {
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->with('famstock', 'allowed_group', '')->willReturn($group);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isInGroup')->willReturn($inGroup);
		$groups->method('isAdmin')->willReturn($admin);
		return new AccessService($config, $groups, $this->l10n());
	}

	public function testAnonymousIsDenied(): void {
		$this->assertFalse($this->service('')->canAccess(null));
	}

	public function testEveryoneWhenNoGroupConfigured(): void {
		$this->assertTrue($this->service('')->canAccess('bob'));
	}

	public function testGroupRestriction(): void {
		$this->assertFalse($this->service('famille')->canAccess('bob'));
		$this->assertTrue($this->service('famille', inGroup: true)->canAccess('bob'));
		$this->assertTrue($this->service('famille', admin: true)->canAccess('root'));
	}

	public function testOnlyAdminsMayEditCategories(): void {
		$this->assertFalse($this->service('', admin: true)->isAdmin(null));
		$this->assertFalse($this->service('')->isAdmin('bob'));
		$this->assertTrue($this->service('', admin: true)->isAdmin('root'));
		$this->assertNotContains(Capabilities::EDIT_CATEGORIES, Capabilities::featuresFor(false));
		$this->assertContains(Capabilities::EDIT_CATEGORIES, Capabilities::featuresFor(true));
	}

	public function testSettingAnUnknownGroupIsRejected(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willReturn(false);
		$config = $this->createMock(IConfig::class);
		$config->expects($this->never())->method('setAppValue');
		$this->expectException(ValidationException::class);
		(new AccessService($config, $groups, $this->l10n()))->setAllowedGroup('nope');
	}

	public function testClearingTheGroup(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->once())->method('deleteAppValue')->with('famstock', 'allowed_group');
		(new AccessService($config, $this->createMock(IGroupManager::class), $this->l10n()))->setAllowedGroup('  ');
	}
}
