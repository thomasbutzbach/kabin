<?php

declare(strict_types=1);

namespace Kabin\Http;

/**
 * Fehler, der als JSON mit passendem HTTP-Status ausgeliefert wird.
 * Die Message ist bewusst für den Client bestimmt (keine internen Details).
 */
final class ApiException extends \RuntimeException
{
    public function __construct(int $status, string $message)
    {
        parent::__construct($message, $status);
    }

    public function status(): int
    {
        return (int) $this->getCode();
    }

    public static function badRequest(string $message = 'Ungültige Anfrage.'): self
    {
        return new self(400, $message);
    }

    public static function unauthorized(string $message = 'Nicht angemeldet.'): self
    {
        return new self(401, $message);
    }

    public static function forbidden(string $message = 'Zugriff verweigert.'): self
    {
        return new self(403, $message);
    }

    public static function notFound(string $message = 'Nicht gefunden.'): self
    {
        return new self(404, $message);
    }

    public static function conflict(string $message = 'Konflikt mit dem aktuellen Zustand.'): self
    {
        return new self(409, $message);
    }
}
