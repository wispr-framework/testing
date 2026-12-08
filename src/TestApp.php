<?php

declare(strict_types=1);

namespace Wispr\Testing;

use Wispr\Container;
use Wispr\Csrf\Csrf;
use Wispr\ErrorCatalogue;
use Wispr\HttpError;
use Wispr\Kernel;
use Wispr\Request;
use Wispr\Session\Cookie;
use Wispr\Session\FileStore;
use Wispr\Session\Session;

/**
 * An in-process HTTP client for an application built on the kernel.
 *
 * It boots the application the way a front controller does — boot.php, the
 * PSR-4 prefixes it declares, the kernel helpers, the compiled map — then
 * dispatches each request through the same Kernel and keeps the session cookie
 * between calls. Nothing is written inside the application directory: sessions
 * live in a temporary directory this object removes when it goes out of scope.
 */
final class TestApp
{
    private const SESSION_TTL = 7200;

    private readonly string $root;

    private readonly Container $container;

    private readonly bool $discover;

    private readonly bool $verbose;

    /** @var array<string, string> */
    private array $prefixes;

    /** @var array<string, string> */
    private array $scan;

    /** @var array<string, string> */
    private array $cookies = [];

    private readonly string $sessionDir;

    /**
     * @param string               $root      directory holding boot.php and app.map.php
     * @param Container|null       $container application services, or an empty one
     * @param array<string, mixed> $options   `discover` compiles sources at boot instead of
     *                                        reading app.map.php; `verbose` adds error detail
     *                                        to rendered failures (default true)
     */
    public function __construct(string $root, ?Container $container = null, array $options = [])
    {
        $real = realpath($root);

        if ($real === false || !is_file($real . '/boot.php')) {
            throw new \InvalidArgumentException(sprintf(
                'No Wispr application at %s: boot.php is missing.',
                $root,
            ));
        }

        $this->root = $real;

        $boot = require $this->root . '/boot.php';
        $this->prefixes = self::prefixesOf($boot, 'autoload');
        $this->scan = self::prefixesOf($boot, 'scan');

        $this->registerAutoloader();
        $this->requireHelpers();

        $this->container = $container ?? new Container();
        $this->discover = ($options['discover'] ?? false) === true;
        $this->verbose = ($options['verbose'] ?? true) !== false;

        $this->sessionDir = sys_get_temp_dir() . '/wispr-testing-' . bin2hex(random_bytes(8));
    }

    /**
     * boot.php is data, not code: a malformed one must fail with a message that
     * names the key, not with a TypeError inside the client.
     *
     * @return array<string, string>
     */
    private static function prefixesOf(mixed $boot, string $key): array
    {
        if (!is_array($boot) || !is_array($boot[$key] ?? null)) {
            throw new \InvalidArgumentException(sprintf(
                'boot.php must return an array with a "%s" map of PSR-4 prefixes.',
                $key,
            ));
        }

        $prefixes = [];

        foreach ($boot[$key] as $prefix => $directory) {
            if (!is_string($prefix) || !is_string($directory)) {
                throw new \InvalidArgumentException(sprintf(
                    'boot.php "%s" must map string prefixes to string directories.',
                    $key,
                ));
            }

            $prefixes[$prefix] = rtrim($directory, '/\\') . '/';
        }

        return $prefixes;
    }

    /**
     * The prefixes are copied into the closure: the autoloader lives for the
     * process, and capturing $this would keep this client (and its temporary
     * directory) alive until shutdown.
     */
    private function registerAutoloader(): void
    {
        $prefixes = $this->prefixes;

        spl_autoload_register(static function (string $class) use ($prefixes): void {
            foreach ($prefixes as $prefix => $directory) {
                if (!str_starts_with($class, $prefix)) {
                    continue;
                }

                $file = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

                if (is_file($file)) {
                    require_once $file;

                    return;
                }
            }
        });
    }

    private function requireHelpers(): void
    {
        $kernel = $this->prefixes['Wispr\\'] ?? null;

        if ($kernel === null) {
            throw new \InvalidArgumentException('boot.php must declare a "Wispr\\\\" autoload prefix.');
        }

        $helpers = $kernel . 'helpers.php';

        if (!is_file($helpers)) {
            throw new \InvalidArgumentException('The kernel helpers were not found at ' . $helpers . '.');
        }

        require_once $helpers;
    }

    /** @param array<string, string> $headers */
    public function get(string $path, array $headers = []): TestResponse
    {
        return $this->dispatch('GET', $path, [], $headers);
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $headers
     */
    public function post(string $path, array $data = [], array $headers = []): TestResponse
    {
        return $this->dispatch('POST', $path, $data, $headers);
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $headers
     */
    public function put(string $path, array $data = [], array $headers = []): TestResponse
    {
        return $this->dispatch('PUT', $path, $data, $headers);
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $headers
     */
    public function patch(string $path, array $data = [], array $headers = []): TestResponse
    {
        return $this->dispatch('PATCH', $path, $data, $headers);
    }

    /** @param array<string, string> $headers */
    public function delete(string $path, array $headers = []): TestResponse
    {
        return $this->dispatch('DELETE', $path, [], $headers);
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $headers
     */
    private function dispatch(string $method, string $path, array $data, array $headers): TestResponse
    {
        // A query string is part of the request target, not of the path: split it
        // here, exactly as the entries PHP parses into $_GET.
        $query = [];

        if (str_contains($path, '?')) {
            [$path, $raw] = explode('?', $path, 2);
            parse_str($raw, $query);
        }

        $request = Request::create($method, $path, $data, $headers, $query);

        $session = Session::load(
            $this->cookies[Session::COOKIE] ?? null,
            new FileStore($this->sessionDir),
            self::SESSION_TTL,
            false,
        );
        $csrf = new Csrf($session);

        // The front controller builds a container per request. Cloning keeps the
        // caller's bindings while giving every dispatch fresh autowired services,
        // so no service can answer with the previous request's session.
        $container = clone $this->container;
        $container->set($session);
        $container->set($csrf);

        try {
            // Same order as public/index.php: no handler can forget the guard.
            $csrf->guard($request);
            $kernel = $this->kernel($container);
        } catch (HttpError $e) {
            return new TestResponse(Kernel::renderError($request, $e, $this->verbose));
        }

        $response = $kernel->handle($request);
        $session->save();
        $this->remember($session->cookie());

        return new TestResponse($response);
    }

    private function kernel(Container $container): Kernel
    {
        if ($this->discover) {
            return Kernel::discover($this->scan, $container, $this->verbose);
        }

        $file = $this->root . '/app.map.php';

        if (!is_file($file)) {
            throw ErrorCatalogue::error('E_MAP_MISSING');
        }

        $map = require $file;

        if (!is_array($map)) {
            throw ErrorCatalogue::error('E_MAP_INVALID', ['entry' => 'map']);
        }

        /** @var array{routes: list<array<mixed>>, commands: list<array<mixed>>, sources?: array<string, mixed>} $map */
        return Kernel::fromMap($map, $this->root, $container, $this->verbose);
    }

    private function remember(?Cookie $cookie): void
    {
        if ($cookie === null) {
            return;
        }

        if ($cookie->value === '') {
            unset($this->cookies[$cookie->name]);

            return;
        }

        $this->cookies[$cookie->name] = $cookie->value;
    }

    /**
     * Sessions are temporary by design: a suite must not leave files behind,
     * and must never write inside the application it tests.
     */
    public function __destruct()
    {
        $files = glob($this->sessionDir . '/*');

        foreach ($files === false ? [] : $files as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        if (is_dir($this->sessionDir)) {
            @rmdir($this->sessionDir);
        }
    }
}
