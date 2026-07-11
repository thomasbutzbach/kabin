<?php

declare(strict_types=1);

/**
 * Router-Skript nur für den PHP-Entwicklungsserver:
 *   php -S localhost:8000 -t public public/router.php
 *
 * Leitet /api/* an den API-Front-Controller und lässt statische Dateien
 * (install.php, Assets) unverändert vom Built-in-Server ausliefern.
 * In Produktion übernimmt Apache diese Aufgabe via .htaccess.
 */

$uri = \parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($uri === '/api' || \str_starts_with($uri, '/api/')) {
    require __DIR__ . '/api/index.php';
    return true;
}

// Existierende Datei (Assets, install.php) direkt ausliefern lassen.
if ($uri !== '/' && \is_file(__DIR__ . $uri)) {
    return false;
}

// Alles andere: App-Shell.
require __DIR__ . '/index.php';
return true;
