<?php

declare(strict_types=1);

namespace Kabin;

/**
 * Liest die aktuelle Version aus der Datei VERSION im Projekt-Root.
 * Fällt auf 'dev' zurück, falls die Datei fehlt oder leer ist.
 */
final class Version
{
    public static function current(): string
    {
        $file = Config::rootPath() . '/VERSION';
        if (!\is_file($file)) {
            return 'dev';
        }

        $value = \trim((string) \file_get_contents($file));

        return $value === '' ? 'dev' : $value;
    }
}
