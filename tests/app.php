<?php

declare(strict_types=1);

/**
 * The client contract: one boot, one dispatch, and the response surface a test
 * reads.
 *
 * Run: php8.6 packages/testing/tests/app.php
 */

use Wispr\Testing\TestApp;
use Wispr\Testing\TestResponse;

require __DIR__ . '/bootstrap.php';

$h = new Harness();
$root = __DIR__ . '/fixtures/app';
$app = new TestApp($root);

echo "routes\n";
$home = $app->get('/');
$h->ok('GET / is 200', $home->status() === 200);
$h->ok('the body is the rendered page', str_contains($home->body(), 'action="/contact"'));
$h->ok(
    'the page carries a CSRF field for the session',
    preg_match('/name="_csrf_token" value="[a-f0-9]{64}"/', $home->body()) === 1,
);
$h->ok('a header is read case-insensitively', $home->header('x-content-type-options') === 'nosniff');
$h->ok('the content type is HTML', str_contains((string) $home->header('Content-Type'), 'text/html'));
$h->ok('a 200 has no Location', $home->location() === null);
$withQuery = $app->get('/?page=2');
$h->ok('a query string does not break routing', $withQuery->status() === 200);

echo "errors\n";
$missing = $app->get('/nowhere');
$h->ok('an unknown route is 404', $missing->status() === 404);
$h->ok('the body names E_ROUTE_NOT_FOUND', str_contains($missing->body(), 'E_ROUTE_NOT_FOUND'));

echo "json\n";
$ping = $app->get('/api/ping');
$h->ok('GET /api/ping is 200', $ping->status() === 200);
$data = $ping->json();
$h->ok('json() decodes the body', is_array($data) && ($data['status'] ?? null) === 'ok');
$h->throws('json() refuses an HTML body', static fn (): mixed => $home->json(), RuntimeException::class);

echo "assertStatus\n";
$h->ok('assertStatus returns the response on a match', $home->assertStatus(200) === $home);
$h->throws('assertStatus throws on a mismatch', static fn (): TestResponse => $home->assertStatus(500), RuntimeException::class);

try {
    $home->assertStatus(500);
    $h->ok('the mismatch message names both statuses and the body', false);
} catch (RuntimeException $e) {
    $h->ok(
        'the mismatch message names both statuses and the body',
        str_contains($e->getMessage(), 'Expected HTTP 500')
            && str_contains($e->getMessage(), 'got 200')
            && str_contains($e->getMessage(), 'Contact'),
    );
}

echo "discovery boot\n";
$discovered = new TestApp($root, null, ['discover' => true]);
$live = $discovered->get('/');
$h->ok('discover reads the sources instead of app.map.php', $live->status() === 200);
$h->ok('the discovered route renders the same page', str_contains($live->body(), 'action="/contact"'));

exit($h->report());
