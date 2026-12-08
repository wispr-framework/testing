<?php

declare(strict_types=1);

namespace Wispr\Testing;

use Wispr\Response;

/**
 * One dispatch, read from the outside: the status, the body, the headers and
 * the two assertions a test actually needs.
 */
final class TestResponse
{
    public function __construct(private readonly Response $response)
    {
    }

    public function status(): int
    {
        return $this->response->status();
    }

    public function body(): string
    {
        return $this->response->body();
    }

    /**
     * Decodes a JSON body as an array. A body that is not JSON is a test bug,
     * not a client bug: it throws rather than returning null.
     */
    public function json(): mixed
    {
        try {
            return json_decode($this->body(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException(
                'The response body is not JSON: ' . $this->excerpt(),
                0,
                $e,
            );
        }
    }

    public function header(string $name): ?string
    {
        foreach ($this->response->headers() as $header => $value) {
            if (strcasecmp($header, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    public function location(): ?string
    {
        return $this->header('Location');
    }

    /**
     * The assertion form: a mismatch explains itself instead of leaving the
     * reader to dump the body by hand.
     */
    public function assertStatus(int $code): self
    {
        if ($this->status() === $code) {
            return $this;
        }

        throw new \RuntimeException(sprintf(
            'Expected HTTP %d, got %d. Body: %s',
            $code,
            $this->status(),
            $this->excerpt(),
        ));
    }

    private function excerpt(): string
    {
        $body = trim((string) preg_replace('/\s+/', ' ', $this->body()));

        return $body === '' ? '(empty)' : (mb_strlen($body) > 500 ? mb_substr($body, 0, 500) . '…' : $body);
    }
}
