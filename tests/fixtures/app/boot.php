<?php

declare(strict_types=1);

/**
 * The fixture application the testing package exercises. It is deliberately
 * small, and self-contained: the kernel is the only thing it borrows, and it
 * says where the kernel lives rather than the package reaching into apps/.
 */
if (PHP_VERSION_ID < 80600) {
    $message = 'Wispr requires PHP 8.6 or newer, this is ' . PHP_VERSION . '.';

    // STDERR is defined in the CLI SAPI only. A web server that meets this
    // guard must answer a 500, not die of an undefined constant.
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }

    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

$kernel = dirname(__DIR__, 5) . '/src/';

// In this workshop the kernel sits at the repository root; once the package is
// installed on its own, it comes from Composer.
if (!is_dir($kernel)) {
    $kernel = dirname(__DIR__, 3) . '/vendor/wispr/core/src/';
}

return [
    'autoload' => [
        'App\\' => __DIR__ . '/app/',
        'Wispr\\' => $kernel,
    ],
    'scan' => [
        'App\\' => __DIR__ . '/app/',
    ],
];
