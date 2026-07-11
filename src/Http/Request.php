<?php

declare(strict_types=1);

namespace Kabin\Http;

/**
 * Kapselt die eingehende HTTP-Anfrage: Methode, Pfad, JSON-Body, Header.
 */
final class Request
{
    private string $method;
    private string $path;
    private array $body;
    private array $headers;

    public function __construct(string $method, string $path, array $body, array $headers)
    {
        $this->method  = $method;
        $this->path    = $path;
        $this->body    = $body;
        $this->headers = $headers;
    }

    public static function fromGlobals(): self
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        // Pfad aus dem URI, das führende /api-Präfix abschneiden.
        $uri = \parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if ($uri === '/api' || \str_starts_with($uri, '/api/')) {
            $uri = \substr($uri, 4);
        }
        $path = '/' . \trim((string) $uri, '/');

        $raw  = \file_get_contents('php://input') ?: '';
        $body = [];
        if ($raw !== '') {
            $decoded = \json_decode($raw, true);
            if (\is_array($decoded)) {
                $body = $decoded;
            }
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (\str_starts_with($key, 'HTTP_')) {
                $name = \strtolower(\str_replace('_', '-', \substr($key, 5)));
                $headers[$name] = $value;
            }
        }

        return new self($method, $path, $body, $headers);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isWrite(): bool
    {
        return \in_array($this->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $default;
    }

    /**
     * Ob ein Feld im Body vorhanden ist (auch wenn sein Wert null ist).
     * Nötig, um "nicht gesendet" von "bewusst auf null gesetzt" zu trennen.
     */
    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->body);
    }

    public function header(string $name): ?string
    {
        return $this->headers[\strtolower($name)] ?? null;
    }
}
