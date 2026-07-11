<?php

declare(strict_types=1);

namespace Kabin\Http;

/**
 * Sendet HTTP-Security-Header (Defense-in-Depth).
 *
 * Die Content-Security-Policy unterscheidet sich je Kontext, die übrigen
 * Header sind überall gleich. Skripte laufen ausschließlich self-hosted,
 * daher bleibt `script-src 'self'` ohne 'unsafe-inline'. Inline-`style=`-
 * Attribute nutzt die App-Oberfläche jedoch (z. B. Board-Farben), deshalb
 * erlaubt `style-src` 'unsafe-inline'.
 */
final class Security
{
    /** App-Shell: nur self-hosted Assets, kein Inline-JS. */
    public const CSP_APP = "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: https:; object-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'";

    /** JSON-API: es wird nichts gerendert, alles zusperren. */
    public const CSP_API = "default-src 'none'; frame-ancestors 'none'; base-uri 'none'";

    /** Installer: nutzt einen Inline-<style>-Block. */
    public const CSP_INSTALLER = "default-src 'self'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data:; object-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'";

    public static function apply(string $csp): void
    {
        if (\headers_sent()) {
            return;
        }
        \header('X-Content-Type-Options: nosniff');
        \header('X-Frame-Options: DENY');
        \header('Referrer-Policy: no-referrer');
        \header('Content-Security-Policy: ' . $csp);
    }
}
