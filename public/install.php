<?php

declare(strict_types=1);

/**
 * Installer. Läuft nur, solange keine config.local.php existiert.
 *
 * Sammelt DB-Zugangsdaten und ein Account-Passwort, testet die Verbindung,
 * legt das Schema an, hasht das Passwort und schreibt config.local.php.
 * Danach deaktiviert sich der Installer selbst (Config vorhanden).
 */

use Kabin\Config;

require \dirname(__DIR__) . '/vendor/autoload.php';

\Kabin\Http\Security::apply(\Kabin\Http\Security::CSP_INSTALLER);

$configPath = Config::filePath();
$schemaPath = Config::rootPath() . '/sql/schema.sql';

$alreadyInstalled = Config::exists();
$errors  = [];
$success = false;

// Formularwerte (mit Defaults für lokale Entwicklung).
$form = [
    'db_host' => $_POST['db_host'] ?? '127.0.0.1',
    'db_port' => $_POST['db_port'] ?? '3306',
    'db_name' => $_POST['db_name'] ?? 'kabin',
    'db_user' => $_POST['db_user'] ?? '',
    'db_pass' => $_POST['db_pass'] ?? '',
    'https'   => isset($_POST['https']),
];

if (!$alreadyInstalled && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['password_confirm'] ?? '');

    if (\trim($form['db_name']) === '' || \trim($form['db_user']) === '') {
        $errors[] = 'Datenbankname und Datenbank-Benutzer sind erforderlich.';
    }
    if (\mb_strlen($password) < 8) {
        $errors[] = 'Das Account-Passwort muss mindestens 8 Zeichen lang sein.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Die beiden Passwörter stimmen nicht überein.';
    }

    if ($errors === []) {
        try {
            $pdo = connect_or_create($form);
            $pdo->exec((string) \file_get_contents($schemaPath));

            $config = [
                'db' => [
                    'host' => (string) $form['db_host'],
                    'port' => (int) $form['db_port'],
                    'name' => (string) $form['db_name'],
                    'user' => (string) $form['db_user'],
                    'pass' => (string) $form['db_pass'],
                ],
                'auth' => [
                    'password_hash' => \password_hash($password, PASSWORD_DEFAULT),
                ],
                'session' => [
                    'name'   => 'kabin_session',
                    'secure' => (bool) $form['https'],
                ],
            ];

            $written = \file_put_contents(
                $configPath,
                "<?php\n\nreturn " . \var_export($config, true) . ";\n",
                LOCK_EX
            );
            if ($written === false) {
                throw new \RuntimeException('config.local.php konnte nicht geschrieben werden (Schreibrechte?).');
            }

            $success = true;
        } catch (\Throwable $e) {
            $errors[] = 'Installation fehlgeschlagen: ' . $e->getMessage();
        }
    }
}

/**
 * Verbindet zur Datenbank; legt sie bei Bedarf an, falls die Rechte reichen.
 */
function connect_or_create(array $form): \PDO
{
    $opts = [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION];
    $host = (string) $form['db_host'];
    $port = (int) $form['db_port'];
    $name = (string) $form['db_name'];

    try {
        return new \PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $form['db_user'], $form['db_pass'], $opts);
    } catch (\PDOException $e) {
        // DB existiert evtl. noch nicht: ohne dbname verbinden und anlegen.
        $server = new \PDO("mysql:host={$host};port={$port};charset=utf8mb4", $form['db_user'], $form['db_pass'], $opts);
        $server->exec("CREATE DATABASE IF NOT EXISTS `" . \str_replace('`', '', $name) . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        return new \PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $form['db_user'], $form['db_pass'], $opts);
    }
}

function e(string $v): string
{
    return \htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f2ede3">
    <title>kabin – Installation</title>
    <link rel="icon" href="/assets/favicon.ico" sizes="any">
    <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
    <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
    <style>
        body { font-family: system-ui, sans-serif; max-width: 32rem; margin: 3rem auto; padding: 0 1rem; line-height: 1.5; }
        h1 { font-size: 1.4rem; }
        label { display: block; margin: 0.8rem 0 0.2rem; font-weight: 600; }
        input[type=text], input[type=password], input[type=number] { width: 100%; padding: 0.5rem; box-sizing: border-box; }
        .row { display: flex; gap: 0.5rem; }
        .row > div { flex: 1; }
        button { margin-top: 1.2rem; padding: 0.6rem 1.2rem; font-size: 1rem; cursor: pointer; }
        .box { padding: 0.8rem 1rem; border-radius: 6px; margin: 1rem 0; }
        .error { background: #fdecea; color: #611a15; }
        .ok { background: #e7f6ec; color: #1b5e20; }
        .hint { color: #666; font-size: 0.85rem; }
    </style>
</head>
<body>
    <h1>kabin – Installation</h1>

    <?php if ($alreadyInstalled): ?>
        <div class="box ok">
            kabin ist bereits installiert. Aus Sicherheitsgründen ist der Installer deaktiviert.
            Lösche <code>public/install.php</code> und öffne die <a href="/">App</a>.
        </div>
    <?php elseif ($success): ?>
        <div class="box ok">
            <strong>Installation erfolgreich.</strong><br>
            Bitte lösche jetzt <code>public/install.php</code> und öffne die <a href="/">App</a>.
        </div>
    <?php else: ?>
        <?php foreach ($errors as $error): ?>
            <div class="box error"><?= e($error) ?></div>
        <?php endforeach; ?>

        <form method="post">
            <div class="row">
                <div>
                    <label for="db_host">Datenbank-Host</label>
                    <input type="text" id="db_host" name="db_host" value="<?= e((string) $form['db_host']) ?>">
                </div>
                <div>
                    <label for="db_port">Port</label>
                    <input type="number" id="db_port" name="db_port" value="<?= e((string) $form['db_port']) ?>">
                </div>
            </div>

            <label for="db_name">Datenbankname</label>
            <input type="text" id="db_name" name="db_name" value="<?= e((string) $form['db_name']) ?>">

            <label for="db_user">Datenbank-Benutzer</label>
            <input type="text" id="db_user" name="db_user" value="<?= e((string) $form['db_user']) ?>">

            <label for="db_pass">Datenbank-Passwort</label>
            <input type="password" id="db_pass" name="db_pass" value="<?= e((string) $form['db_pass']) ?>">

            <hr style="margin: 1.5rem 0;">

            <label for="password">Account-Passwort (für den Login)</label>
            <input type="password" id="password" name="password" autocomplete="new-password">
            <div class="hint">Mindestens 8 Zeichen. Es gibt genau einen Account.</div>

            <label for="password_confirm">Passwort wiederholen</label>
            <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password">

            <label style="font-weight: normal; margin-top: 1rem;">
                <input type="checkbox" name="https" <?= $form['https'] ? 'checked' : '' ?>>
                Über HTTPS erreichbar (Secure-Cookie aktivieren)
            </label>

            <button type="submit">Installieren</button>
        </form>
    <?php endif; ?>
</body>
</html>
