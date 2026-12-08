<?php

declare(strict_types=1);

/**
 * The package is not in the repository's composer.json, so its suites register
 * their own PSR-4 autoloader, exactly as a consuming app's composer install
 * would.
 */

require __DIR__ . '/Harness.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Wispr\\Testing\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});
