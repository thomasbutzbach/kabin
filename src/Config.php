<?php

declare(strict_types=1);

namespace Kabin;

/**
 * Lädt und kapselt die lokale Konfiguration (config.local.php).
 *
 * Die Config-Datei liegt im Projekt-Root und wird vom Installer geschrieben.
 * Existiert sie nicht, gilt die App als "nicht installiert".
 */
final class Config
{
    private array $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public static function rootPath(): string
    {
        return \dirname(__DIR__);
    }

    public static function filePath(): string
    {
        return self::rootPath() . '/config.local.php';
    }

    public static function exists(): bool
    {
        return \is_file(self::filePath());
    }

    /**
     * Lädt config.local.php (die ein Array zurückgibt).
     *
     * @throws \RuntimeException wenn die Datei fehlt oder kein Array liefert.
     */
    public static function load(): self
    {
        if (!self::exists()) {
            throw new \RuntimeException('Konfiguration fehlt – bitte den Installer ausführen.');
        }

        $data = require self::filePath();

        if (!\is_array($data)) {
            throw new \RuntimeException('config.local.php muss ein Array zurückgeben.');
        }

        return new self($data);
    }

    /**
     * Wert über Punktnotation lesen, z. B. get('db.host').
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->data;

        foreach (\explode('.', $key) as $segment) {
            if (!\is_array($value) || !\array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }
}
