<?php

declare(strict_types=1);

namespace Kabin;

use Kabin\Http\ApiException;
use Kabin\Http\Request;

/**
 * Single-User-Authentifizierung über PHP-Sessions plus CSRF-Schutz.
 *
 * Es gibt genau einen Account; das Passwort ist als Hash in der Config
 * hinterlegt. Angemeldet-Status und CSRF-Token leben in der Session.
 */
final class Auth
{
    private Config $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * Startet die Session mit sicheren Cookie-Parametern.
     * $secure sollte bei HTTPS true sein (aus der Config).
     */
    public function startSession(): void
    {
        if (\session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        \session_name((string) $this->config->get('session.name', 'kabin_session'));
        \session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'secure'   => (bool) $this->config->get('session.secure', false),
            'samesite' => 'Lax',
        ]);
        \session_start();
    }

    public function attempt(string $password): bool
    {
        $hash = (string) $this->config->get('auth.password_hash', '');
        if ($hash === '' || !\password_verify($password, $hash)) {
            return false;
        }

        // Session-Fixation vermeiden.
        \session_regenerate_id(true);
        $_SESSION['authenticated'] = true;

        return true;
    }

    public function check(): bool
    {
        return ($_SESSION['authenticated'] ?? false) === true;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (\ini_get('session.use_cookies')) {
            $params = \session_get_cookie_params();
            \setcookie(\session_name(), '', [
                'expires'  => \time() - 42000,
                'path'     => $params['path'],
                'httponly' => true,
                'secure'   => $params['secure'],
                'samesite' => 'Lax',
            ]);
        }
        \session_destroy();
    }

    /**
     * @throws ApiException 401 wenn nicht angemeldet.
     */
    public function requireLogin(): void
    {
        if (!$this->check()) {
            throw ApiException::unauthorized();
        }
    }

    public function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = \bin2hex(\random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    /**
     * Prüft den CSRF-Token bei schreibenden Anfragen (Header X-CSRF-Token).
     *
     * @throws ApiException 403 bei fehlendem/falschem Token.
     */
    public function verifyCsrf(Request $request): void
    {
        if (!$request->isWrite()) {
            return;
        }

        $sent     = (string) ($request->header('X-CSRF-Token') ?? '');
        $expected = (string) ($_SESSION['csrf_token'] ?? '');

        if ($expected === '' || !\hash_equals($expected, $sent)) {
            throw ApiException::forbidden('Ungültiger CSRF-Token.');
        }
    }
}
