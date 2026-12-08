<?php

declare(strict_types=1);

/**
 * The reason the client exists: a session and a CSRF token span requests, so
 * the real flow — page, token, POST, flash — is a test, not a mock.
 *
 * Run: php8.6 packages/testing/tests/csrf.php
 */

use Wispr\Testing\TestApp;

require __DIR__ . '/bootstrap.php';

$h = new Harness();
$root = __DIR__ . '/fixtures/app';
$app = new TestApp($root);

$tokenOf = static function (string $html): ?string {
    return preg_match('/name="_csrf_token" value="([a-f0-9]{64})"/', $html, $matches) === 1
        ? $matches[1]
        : null;
};

$valid = ['email' => 'ada@example.test', 'message' => 'A message that is long enough.'];

echo "guard\n";
$token = $tokenOf($app->get('/')->body());
$h->ok('a GET starts a session and renders a token', $token !== null);

$refused = $app->post('/contact', $valid);
$h->ok('a POST without the token is 403', $refused->status() === 403);
$h->ok('the refusal names E_CSRF', str_contains($refused->body(), 'E_CSRF'));

echo "validation and flash\n";
$invalid = $app->post('/contact', [
    '_csrf_token' => $token,
    'email' => 'not-an-email',
    'message' => 'short',
]);
$h->ok('a POST with the token reaches the handler', $invalid->status() === 303);
$h->ok('the redirect points at /', $invalid->location() === '/');

$afterInvalid = $app->get('/');
$h->ok(
    'the next request reads the validation flash from the same session',
    str_contains($afterInvalid->body(), 'must be a valid email address'),
);

echo "round trip\n";
$token = $tokenOf($afterInvalid->body());
$posted = $app->post('/contact', ['_csrf_token' => $token] + $valid);
$h->ok('the token from the page is accepted', $posted->status() === 303);
$h->ok('a successful POST redirects to /', $posted->location() === '/');

$afterSuccess = $app->get('/');
$h->ok('the success flash survives the redirect', str_contains($afterSuccess->body(), 'Thanks'));
$h->ok('the flash is consumed by the read', !str_contains($app->get('/')->body(), 'Thanks'));

echo "header token\n";
$byHeader = $app->post('/contact', $valid, ['X-CSRF-Token' => (string) $tokenOf($afterSuccess->body())]);
$h->ok('the token in the X-CSRF-Token header is accepted', $byHeader->status() === 303);

echo "cookie-less client\n";
$fresh = new TestApp($root);
$cookieLess = $fresh->post('/contact', $valid);
$h->ok('with no session cookie, CSRF has nothing to protect and does not block', $cookieLess->status() === 303);
$h->ok('the POST itself started a session the next request shares', str_contains($fresh->get('/')->body(), 'Thanks'));

$other = new TestApp($root);
$h->ok('a second client does not inherit the first client\'s session', !str_contains($other->get('/')->body(), 'Thanks'));

exit($h->report());
