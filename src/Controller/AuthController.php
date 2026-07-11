<?php

declare(strict_types=1);

namespace Kabin\Controller;

use Kabin\Auth;
use Kabin\Http\ApiException;
use Kabin\Http\Request;
use Kabin\Http\Response;

/**
 * Login/Logout und Session-Status. Nutzt keinen DB-Zugriff.
 */
final class AuthController
{
    private Auth $auth;
    private Request $request;

    public function __construct(Auth $auth, Request $request)
    {
        $this->auth    = $auth;
        $this->request = $request;
    }

    public function login(): void
    {
        $password = $this->request->input('password');
        if (!\is_string($password) || $password === '') {
            throw ApiException::badRequest('Passwort erforderlich.');
        }

        if (!$this->auth->attempt($password)) {
            throw ApiException::unauthorized('Falsches Passwort.');
        }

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
