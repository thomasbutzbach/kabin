<?php

declare(strict_types=1);

namespace Kabin\Controller;

use Kabin\Database;
use Kabin\Http\ApiException;
use Kabin\Http\Request;

/**
 * Basis für alle API-Controller: Zugriff auf DB/Request plus
 * kleine Validierungs-Helfer, die bei Fehlern eine ApiException werfen.
 */
abstract class Controller
{
    protected Database $db;
    protected Request $request;

    public function __construct(Database $db, Request $request)
    {
        $this->db      = $db;
        $this->request = $request;
    }

    protected function requireString(string $key, int $maxLength = 65535): string
    {
        $value = $this->request->input($key);
        if (!\is_string($value) || \trim($value) === '') {
            throw ApiException::badRequest("Feld '{$key}' ist erforderlich.");
        }
        $value = \trim($value);
        if (\mb_strlen($value) > $maxLength) {
            throw ApiException::badRequest("Feld '{$key}' ist zu lang (max. {$maxLength}).");
        }

        return $value;
    }

    protected function optionalString(string $key, int $maxLength = 65535): ?string
    {
        $value = $this->request->input($key);
        if ($value === null) {
            return null;
        }
        if (!\is_string($value)) {
            throw ApiException::badRequest("Feld '{$key}' muss Text sein.");
        }
        $value = \trim($value);
        if (\mb_strlen($value) > $maxLength) {
            throw ApiException::badRequest("Feld '{$key}' ist zu lang (max. {$maxLength}).");
        }

        return $value;
    }

    protected function requireInt(string $key): int
    {
        $value = $this->request->input($key);
        if (!\is_int($value) && !(\is_string($value) && \ctype_digit($value))) {
            throw ApiException::badRequest("Feld '{$key}' muss eine ganze Zahl sein.");
        }

        return (int) $value;
    }

    protected function optionalInt(string $key): ?int
    {
        $value = $this->request->input($key);
        if ($value === null) {
            return null;
        }
        if (!\is_int($value) && !(\is_string($value) && \ctype_digit($value))) {
            throw ApiException::badRequest("Feld '{$key}' muss eine ganze Zahl sein.");
        }

        return (int) $value;
    }

    /**
     * Liest eine optionale Hex-Farbe (#rrggbb). Leerstring oder null bedeutet
     * "keine Farbe" (Standard) und liefert null. Andere Formate werden
     * abgelehnt – so gelangt nur validiertes #rrggbb in Datenbank und CSS.
     */
    protected function optionalColor(string $key): ?string
    {
        $value = $this->request->input($key);
        if ($value === null || $value === '') {
            return null;
        }
        if (!\is_string($value) || !\preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            throw ApiException::badRequest("Feld '{$key}' muss eine Farbe im Format #rrggbb sein.");
        }

        return \strtolower($value);
    }
}
