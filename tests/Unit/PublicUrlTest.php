<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Services\PublicUrl;

/**
 * Adresse publique du site : jamais une IP, quelle que soit la configuration.
 */
return static function (TestRunner $test): void {
    $test->suite('Adresse publique du site');

    $avec = static function (string $appUrl, ?string $hote): string {
        $config = new Config(sys_get_temp_dir());
        $config->set('app.url', $appUrl);

        $avant = $_SERVER['HTTP_HOST'] ?? null;

        if ($hote === null) {
            unset($_SERVER['HTTP_HOST']);
        } else {
            $_SERVER['HTTP_HOST'] = $hote;
        }

        $base = (new PublicUrl($config))->base();

        if ($avant === null) {
            unset($_SERVER['HTTP_HOST']);
        } else {
            $_SERVER['HTTP_HOST'] = $avant;
        }

        return $base;
    };

    $test->same('nom de domaine configuré : conservé', 'https://veldra.cc', $avec('https://veldra.cc/', 'www.veldra.cc'));
    $test->same('IP configurée : remplacée par le nom de la requête', 'https://www.veldra.cc', $avec('http://192.0.2.47', 'www.veldra.cc'));
    $test->same('IPv6 configurée : remplacée aussi', 'https://www.veldra.cc', $avec('http://[2001:db8::1]', 'www.veldra.cc:443'));
    $test->same('hôte de requête en IP : jamais repris', 'http://192.0.2.47', $avec('http://192.0.2.47', '198.51.100.7'));
    $test->same('hôte piégé : ignoré', 'http://192.0.2.47', $avec('http://192.0.2.47', 'evil.com/<script>'));
    $test->same('vide et sans requête : vide', '', $avec('', null));
};
