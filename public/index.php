<?php

declare(strict_types=1);

/**
 * App-Shell (Platzhalter).
 *
 * Ohne Konfiguration wird auf den Installer verwiesen. Das eigentliche
 * clientseitig gerenderte Frontend (Login-Ansicht, Boards, Drag & Drop)
 * folgt in einem eigenen Schritt.
 */

require \dirname(__DIR__) . '/vendor/autoload.php';

if (!\Kabin\Config::exists()) {
    \header('Location: /install.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>kabin</title>
</head>
<body>
    <h1>kabin</h1>
    <p>Backend ist installiert. Das Frontend folgt in Kürze.</p>
</body>
</html>
