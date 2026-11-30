<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Middleware\SecurityHeaders;

/**
 * Les en-têtes de sécurité, dont la consigne anti-indexation, sont appliqués
 * à chaque réponse à partir de la configuration réelle.
 */
return static function (TestRunner $test): void {
    $test->suite('En-têtes de sécurité');

    $config = new Config(dirname(__DIR__, 2) . '/config');
    $config->load();

    $middleware = new SecurityHeaders($config);
    $suivant = static fn (Request $request): Response => Response::html('<h1>ok</h1>');

    $reponse = $middleware->handle(Request::create('GET', '/'), $suivant);

    $test->same(
        'X-Robots-Tag : site non indexable',
        'noindex, nofollow, noarchive, noimageindex, max-image-preview:none',
        $reponse->headers()['x-robots-tag'] ?? null,
    );
    $test->same('X-Frame-Options conservé', 'DENY', $reponse->headers()['x-frame-options'] ?? null);
    $test->same('X-Content-Type-Options conservé', 'nosniff', $reponse->headers()['x-content-type-options'] ?? null);
    $test->same('Referrer-Policy conservé', 'no-referrer', $reponse->headers()['referrer-policy'] ?? null);
    $test->assert('CSP présente', isset($reponse->headers()['content-security-policy']));
    $test->assert('Strict-Transport-Security absent en clair', !isset($reponse->headers()['strict-transport-security']));
};
