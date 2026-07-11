<?php

declare(strict_types=1);

/**
 * API-Front-Controller. Liefert ausschließlich JSON.
 *
 * Ablauf: Config prüfen -> DB verbinden -> Session/Auth -> Request routen.
 * /auth/* ist ohne Login erreichbar; alle anderen Endpunkte erfordern Login,
 * schreibende Anfragen zusätzlich einen gültigen CSRF-Token.
 */

use Kabin\Auth;
use Kabin\CardPresenter;
use Kabin\Config;
use Kabin\Controller\ArchiveController;
use Kabin\Controller\AuthController;
use Kabin\Controller\BoardController;
use Kabin\Controller\CardController;
use Kabin\Controller\ImportController;
use Kabin\Controller\LaneController;
use Kabin\Database;
use Kabin\Http\ApiException;
use Kabin\Http\Request;
use Kabin\Http\Response;
use Kabin\Http\Router;
use Kabin\Http\Security;
use Kabin\LoginThrottle;
use Kabin\Markdown;

require \dirname(__DIR__, 2) . '/vendor/autoload.php';

$request = Request::fromGlobals();

try {
    Security::apply(Security::CSP_API);

    if (!Config::exists()) {
        throw new ApiException(503, 'kabin ist noch nicht installiert. Bitte /install.php aufrufen.');
    }

    $config = Config::load();
    $auth   = new Auth($config);
    $auth->startSession();

    // Auth-Routen: ohne Login, ohne CSRF.
    $throttle       = new LoginThrottle(Config::rootPath() . '/login_throttle.json');
    $authController = new AuthController($auth, $request, $throttle);
    $authRouter     = new Router();
    $authRouter->add('POST', '/auth/login', [$authController, 'login']);
    $authRouter->add('POST', '/auth/logout', [$authController, 'logout']);
    $authRouter->add('GET', '/auth/session', [$authController, 'session']);

    if (\str_starts_with($request->path(), '/auth/')) {
        $authRouter->dispatch($request);
        exit;
    }

    // Ab hier: Login-Pflicht, CSRF-Pflicht bei schreibenden Anfragen.
    $auth->requireLogin();
    $auth->verifyCsrf($request);

    $db        = Database::connect((array) $config->get('db', []));
    $presenter = new CardPresenter(new Markdown());

    $boards  = new BoardController($db, $request, $presenter);
    $lanes   = new LaneController($db, $request);
    $cards   = new CardController($db, $request, $presenter);
    $archive = new ArchiveController($db, $request, $presenter);
    $import  = new ImportController($db, $request);

    $router = new Router();

    $router->add('GET', '/boards', [$boards, 'index']);
    $router->add('POST', '/boards', [$boards, 'create']);
    $router->add('GET', '/boards/{id}', [$boards, 'show']);
    $router->add('GET', '/boards/{id}/export', [$boards, 'export']);
    $router->add('PATCH', '/boards/{id}', [$boards, 'update']);
    $router->add('PATCH', '/boards/{id}/move', [$boards, 'move']);
    $router->add('DELETE', '/boards/{id}', [$boards, 'delete']);

    $router->add('POST', '/lanes', [$lanes, 'create']);
    $router->add('PATCH', '/lanes/{id}', [$lanes, 'update']);
    $router->add('PATCH', '/lanes/{id}/move', [$lanes, 'move']);
    $router->add('DELETE', '/lanes/{id}', [$lanes, 'delete']);

    $router->add('POST', '/cards', [$cards, 'create']);
    $router->add('GET', '/cards/{id}', [$cards, 'show']);
    $router->add('PATCH', '/cards/{id}', [$cards, 'update']);
    $router->add('PATCH', '/cards/{id}/move', [$cards, 'move']);
    $router->add('POST', '/cards/{id}/archive', [$cards, 'archive']);
    $router->add('POST', '/cards/{id}/unarchive', [$cards, 'unarchive']);
    $router->add('DELETE', '/cards/{id}', [$cards, 'delete']);

    $router->add('GET', '/archive', [$archive, 'index']);

    $router->add('POST', '/import/trello', [$import, 'trello']);

    $router->dispatch($request);
} catch (ApiException $e) {
    Response::error($e->status(), $e->getMessage());
} catch (\Throwable $e) {
    // Keine internen Details nach außen geben.
    \error_log('[kabin] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    Response::error(500, 'Interner Serverfehler.');
}
