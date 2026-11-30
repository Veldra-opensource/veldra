<?php

declare(strict_types=1);

use AtlasTorrent\Core\Http\ClientIp;
use AtlasTorrent\Core\Http\Request;

/**
 * Adresse réelle derrière les reverse proxys (limitation des tentatives).
 *
 * Régression : derrière le proxy local, toutes les connexions arrivaient de
 * 10.0.0.10 et tous les visiteurs partageaient le compteur « par origine »
 * — quelques échecs suffisaient à afficher « Trop de tentatives » à tout le
 * monde.
 */
return static function (TestRunner $test): void {
    $test->suite('Adresse réelle derrière proxy');

    $proxies = array_merge(['10.0.0.10'], ClientIp::CLOUDFLARE_RANGES);

    $test->same(
        'sans proxy configuré, REMOTE_ADDR fait foi',
        '10.0.0.10',
        ClientIp::resolve('10.0.0.10', '198.51.100.23', null, []),
    );
    $test->same(
        'connexion directe : en-têtes ignorés',
        '203.0.113.7',
        ClientIp::resolve('203.0.113.7', '198.51.100.23', '198.51.100.24', $proxies),
    );
    $test->same(
        'via le proxy : X-Forwarded-For lu',
        '198.51.100.23',
        ClientIp::resolve('10.0.0.10', '198.51.100.23', null, $proxies),
    );
    $test->same(
        'nœud Cloudflare ajouté par le proxy : sauté',
        '198.51.100.23',
        ClientIp::resolve('10.0.0.10', '198.51.100.23, 172.64.0.10', null, $proxies),
    );
    $test->same(
        'adresse forgée à gauche de la chaîne : ignorée',
        '198.51.100.23',
        ClientIp::resolve('10.0.0.10', '6.6.6.6, 198.51.100.23, 172.64.0.10', '6.6.6.6', $proxies),
    );
    $test->same(
        'chaîne entièrement de confiance : CF-Connecting-IP',
        '2001:db8::42',
        ClientIp::resolve('10.0.0.10', '172.64.0.10', '2001:db8::42', $proxies),
    );
    $test->same(
        'aucun en-tête : adresse du proxy',
        '10.0.0.10',
        ClientIp::resolve('10.0.0.10', null, null, $proxies),
    );
    $test->same(
        'entrée illisible : CF-Connecting-IP invalide aussi, adresse du proxy',
        '10.0.0.10',
        ClientIp::resolve('10.0.0.10', 'n\'importe quoi', 'pas-une-ip', $proxies),
    );
    $test->assert('CIDR /24 respecté', ClientIp::inRanges('10.0.0.200', ['10.0.0.0/24']));
    $test->assert('hors CIDR rejeté', !ClientIp::inRanges('10.1.0.1', ['10.0.0.0/24']));
    $test->assert('IPv6 Cloudflare reconnue', ClientIp::inRanges('2606:4700:3030::1', ClientIp::CLOUDFLARE_RANGES));

    $request = Request::create('POST', '/connexion', [], [], [
        'REMOTE_ADDR' => '10.0.0.10',
        'HTTP_X_FORWARDED_FOR' => '198.51.100.23',
    ]);

    $test->same('Request sans proxy de confiance', '10.0.0.10', $request->clientAddress());
    $test->same('Request avec proxy de confiance', '198.51.100.23', $request->clientAddress($proxies));
};
