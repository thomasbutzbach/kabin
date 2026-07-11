<?php

declare(strict_types=1);

namespace Kabin\Controller;

use Kabin\Auth;
use Kabin\Http\ApiException;
use Kabin\Http\Request;
use Kabin\Http\Response;
use Kabin\LoginThrottle;

/**
 * Login/Logout und Session-Status. Nutzt keinen DB-Zugriff.
 */
final class AuthController
{
    private Auth $auth;
    private Request $request;
    private LoginThrottle $throttle;

    public function __construct(Auth $auth, Request $request, LoginThrottle $throttle)
    {
        $this->auth     = $auth;
        $this->request  = $request;
        $this->throttle = $throttle;
    }

    public function login(): void
    {
        // Brute-Force-Bremse: bei aktiver Sperre gar nicht erst prüfen.
        $this->throttle->guard();

        $password = $this->request->input('password');
        if (!\is_string($password) || $password === '') {
            throw ApiException::badRequest('Passwort erforderlich.');
        }

        if (!$this->auth->attempt($password)) {
            $this->throttle->registerFailure();
            \error_log('[kabin] Fehlgeschlagener Login-Versuch von ' . ($_SERVER['REMOTE_ADDR'] ?? '?'));
            throw ApiException::unauthorized('Falsches Passwort.');
        }

        $this->throttle->reset();

        Response::json([
            'authenticated' => true,
            'csrf_token'    => $this->auth->csrfToken(),
        ]);
    }

    public function logout(): void
    {
        $this->auth->logout();
        Response::noContent();
    }

    public function session(): void
    {
        $authenticated = $this->auth->check();
        Response::json([
            'authenticated' => $authenticated,
            'csrf_token'    => $authenticated ? $this->auth->csrfToken() : null,
        ]);
    }
}
