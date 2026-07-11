<?php

/**
 * Beispiel-Konfiguration. NICHT direkt verwenden – der Installer
 * (public/install.php) erzeugt daraus die echte config.local.php.
 *
 * config.local.php ist in .gitignore und darf nicht ins Repo.
 */

return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'kabin',
        'user' => 'kabin',
        'pass' => 'geheim',
    ],
    'auth' => [
        // Mit password_hash() erzeugt; der Installer übernimmt das.
        'password_hash' => '$2y$10$beispielhashbeispielhashbeispielhashbeispielhashbe',
    ],
    'session' => [
        'name'   => 'kabin_session',
        'secure' => false, // true, wenn ausschließlich über HTTPS erreichbar
    ],
];
