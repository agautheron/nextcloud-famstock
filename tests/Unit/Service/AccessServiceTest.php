<?php

declare(strict_types=1);

namespace OCA\FamStock\Tests\Unit\Service;

use OCA\FamStock\Service\AccessService;
use OCP\IConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

class AccessServiceTest extends TestCase {
	private function service(string $group, bool $inGroup = false, bool $admin = false): AccessService {
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->with('famstock', 'allowed_group', '')->willReturn($group);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isInGroup')->willReturn($inGroup);
		$groups->method('isAdmin')->willReturn($admin);
		return new AccessService($config, $groups);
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
}
