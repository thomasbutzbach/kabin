<?php

declare(strict_types=1);

/**
 * App-Shell. Liefert nur das HTML-Grundgerüst; die Oberfläche wird
 * clientseitig gerendert (siehe assets/js/app.js). Ohne Konfiguration
 * geht es zum Installer.
 */

require \dirname(__DIR__) . '/vendor/autoload.php';

if (!\Kabin\Config::exists()) {
    \header('Location: /install.php');
    exit;
}

\Kabin\Http\Security::apply(\Kabin\Http\Security::CSP_APP);

$version = \htmlspecialchars(\Kabin\Version::current(), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>kabin</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
    <div id="app" aria-busy="true" data-version="<?= $version ?>">
        <div class="loading">Lädt …</div>
    </div>

    <!-- Drag & Drop: SortableJS, self-hosted -->
    <script src="/assets/vendor/Sortable.min.js"></script>
    <script type="module" src="/assets/js/app.js"></script>
</body>
</html>
