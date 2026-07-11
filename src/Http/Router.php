<?php

declare(strict_types=1);

namespace Kabin\Http;

/**
 * Minimaler Router: matcht Methode + Pfadmuster und extrahiert {id}-Segmente
 * (nur Ziffern). Handler erhalten die gematchten Parameter als Argumente.
 */
final class Router
{
    /** @var array<int,array{method:string,regex:string,handler:callable}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        $regex = \preg_replace('#\{(\w+)\}#', '(?P<$1>\d+)', $pattern);
        $this->routes[] = [
            'method'  => \strtoupper($method),
            'regex'   => '#^' . $regex . '$#',
            'handler' => $handler,
        ];
    }

    /**
     * @throws ApiException 404 wenn kein Muster passt, 405 bei falscher Methode.
     */
    public function dispatch(Request $request): void
    {
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (!\preg_match($route['regex'], $request->path(), $matches)) {
                continue;
            }
            $pathMatched = true;

            if ($route['method'] !== $request->method()) {
                continue;
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (\is_string($key)) {
                    $params[] = (int) $value;
                }
            }

            ($route['handler'])(...$params);
            return;
        }

        if ($pathMatched) {
            throw new ApiException(405, 'Methode nicht erlaubt.');
        }
        throw ApiException::notFound('Endpunkt nicht gefunden.');
    }
}
