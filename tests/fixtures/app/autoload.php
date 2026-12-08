<?php

declare(strict_types=1);

$boot = require __DIR__ . '/boot.php';
$prefixes = $boot['autoload'];

spl_autoload_register(static function (string $class) use ($prefixes): void {
    foreach ($prefixes as $prefix => $dir) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }

        $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($file)) {
            require_once $file;

            return;
        }
    }
});

require $prefixes['Wispr\\'] . 'helpers.php';
