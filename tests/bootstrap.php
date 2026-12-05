<?php

declare(strict_types=1);

// Unit tests run standalone against the public Nextcloud API (nextcloud/ocp),
// no Nextcloud server needed. Integration tests run against real servers in CI.
require_once __DIR__ . '/../vendor/autoload.php';

// nextcloud/ocp only ships the OCP namespace; map it for autoloading.
spl_autoload_register(static function (string $class): void {
	if (str_starts_with($class, 'OCP\\')) {
		$file = __DIR__ . '/../vendor/nextcloud/ocp/' . str_replace('\\', '/', $class) . '.php';
		if (is_file($file)) {
			require_once $file;
		}
	}
});
