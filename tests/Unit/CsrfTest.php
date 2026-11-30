<?php

declare(strict_types=1);

use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Security\Csrf;
use AtlasTorrent\Middleware\VerifyCsrfToken;

return static function (TestRunner $test): void {
    $test->suite('CSRF');

    $csrf = new Csrf(new InMemorySession());
    $token = $csrf->token();

    $test->assert('jeton suffisamment long', strlen($token) === 64);
    $test->same('jeton stable dans la session', $token, $csrf->token());
    $test->assert('jeton valide accepté', $csrf->isValid($token));
    $test->assert('jeton erroné rejeté', !$csrf->isValid(str_repeat('0', 64)));
    $test->assert('jeton vide rejeté', !$csrf->isValid(''));
    $test->assert('jeton absent rejeté', !$csrf->isValid(null));

    $csrf->rotate();
    $test->assert('rotation invalide l\'ancien jeton', !$csrf->isValid($token));

    $test->suite('VerifyCsrfToken');

    $fresh = new Csrf(new InMemorySession());
    $valid = $fresh->token();
    $middleware = new VerifyCsrfToken($fresh);
    $next = static fn (Request $request): Response => Response::html('passé');

    $test->same(
        'GET traverse sans jeton',
        'passé',
        $middleware->handle(Request::create('GET', '/'), $next)->content(),
    );

    $test->same(
        'POST avec jeton valide traverse',
        'passé',
        $middleware->handle(
            Request::create('POST', '/', [], [Csrf::FIELD => $valid]),
            $next,
        )->content(),
    );

    $test->throws(
        'POST sans jeton est bloqué',
        HttpException::class,
        static fn () => $middleware->handle(Request::create('POST', '/'), $next),
    );

    $test->throws(
        'POST avec jeton erroné est bloqué',
        HttpException::class,
        static fn () => $middleware->handle(
            Request::create('POST', '/', [], [Csrf::FIELD => str_repeat('a', 64)]),
            $next,
        ),
    );

    $test->same(
        'API interne du tracker exemptée (clé serveur à serveur)',
        'passé',
        $middleware->handle(Request::create('POST', '/api/internal/users/verify'), $next)->content(),
    );
};
