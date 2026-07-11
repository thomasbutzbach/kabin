<?php

declare(strict_types=1);

namespace Kabin;

use Kabin\Http\ApiException;

/**
 * Einfache, dateibasierte Brute-Force-Bremse für den Login.
 *
 * Da es genau einen Account gibt, wird global gezählt (nicht pro IP) – so
 * lässt sich der Schutz nicht durch IP-Wechsel umgehen. Nach MAX_FAILS
 * Fehlversuchen innerhalb von WINDOW Sekunden wird der Login für LOCKOUT
 * Sekunden gesperrt. Ein erfolgreicher Login setzt den Zähler zurück.
 *
 * Der Zustand liegt außerhalb von public/ (Projekt-Root) und ist damit – wie
 * config.local.php – nicht über das Web erreichbar.
 *
 * Bewusst „fail open" bei Dateisystemfehlern: Ein nicht schreib-/lesbarer
 * Pfad darf den einzigen Nutzer nicht dauerhaft aussperren.
 */
final class LoginThrottle
{
    private const MAX_FAILS = 5;    // erlaubte Fehlversuche im Fenster
    private const WINDOW    = 900;  // 15 Min Zählfenster
    private const LOCKOUT   = 900;  // 15 Min Sperre bei Überschreitung

    private string $path;

    public function __construct(string $path)
    {
        $this->path = $path;
    }

    /**
     * Prüft vor dem Login-Versuch, ob aktuell eine Sperre aktiv ist.
     *
     * @throws ApiException 429, solange gesperrt.
     */
    public function guard(): void
    {
        $lockedUntil = (int) ($this->read()['locked_until'] ?? 0);
        $remaining   = $lockedUntil - \time();
        if ($remaining > 0) {
            throw new ApiException(429, "Zu viele Fehlversuche. Bitte in {$remaining} Sekunden erneut versuchen.");
        }
    }

    /** Nach einem fehlgeschlagenen Login aufrufen. */
    public function registerFailure(): void
    {
        $now   = \time();
        $state = $this->read();

        $fails   = (int) ($state['fails'] ?? 0);
        $updated = (int) ($state['updated'] ?? 0);

        if ($now - $updated > self::WINDOW) {
            $fails = 0; // Fenster abgelaufen: von vorn zählen
        }
        $fails++;

        $lockedUntil = 0;
        if ($fails >= self::MAX_FAILS) {
            $lockedUntil = $now + self::LOCKOUT;
            $fails       = 0; // nach Ablauf der Sperre wieder frische Versuche
        }

        $this->write(['fails' => $fails, 'updated' => $now, 'locked_until' => $lockedUntil]);
    }

    /** Nach erfolgreichem Login aufrufen: Zähler löschen. */
    public function reset(): void
    {
        if (\is_file($this->path)) {
            @\unlink($this->path);
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function read(): array
    {
        if (!\is_file($this->path)) {
            return [];
        }
        $raw = @\file_get_contents($this->path);
        if ($raw === false || $raw === '') {
            return [];
        }
        $data = \json_decode($raw, true);

        return \is_array($data) ? $data : [];
    }

    /**
     * @param array<string,mixed> $state
     */
    private function write(array $state): void
    {
        @\file_put_contents($this->path, (string) \json_encode($state), LOCK_EX);
    }
}
