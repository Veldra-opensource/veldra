<?php

declare(strict_types=1);

use AtlasTorrent\Core\Cache\ArrayCache;
use AtlasTorrent\Core\Security\Hash;
use AtlasTorrent\Core\Security\RateLimiter;

return static function (TestRunner $test): void {
    $test->suite('Hash (Argon2id)');

    // Coût réduit pour la vitesse des tests ; la production utilise les valeurs
    // de config/security.php.
    $hash = new Hash(['memory_cost' => 8192, 'time_cost' => 1, 'threads' => 1], new ArrayCache());
    $digest = $hash->make('mot-de-passe-test');

    $test->assert('algorithme Argon2id', str_starts_with($digest, '$argon2id$'));
    $test->assert('vérification correcte', $hash->verify('mot-de-passe-test', $digest));
    $test->assert('vérification incorrecte rejetée', !$hash->verify('mauvais', $digest));
    $test->assert('sel unique par hash', $hash->make('x') !== $hash->make('x'));
    $test->assert('secret jamais lisible dans le hash', !str_contains($digest, 'mot-de-passe-test'));

    $test->suite('RateLimiter');

    $limiter = new RateLimiter(new ArrayCache());

    for ($i = 0; $i < 5; ++$i) {
        $limiter->hit('login:atlas', 900);
    }

    $test->assert('blocage atteint au seuil', $limiter->tooManyAttempts('login:atlas', 5));
    $test->same('tentatives restantes à zéro', 0, $limiter->remaining('login:atlas', 5));

    $limiter->clear('login:atlas');
    $test->assert('remise à zéro après succès', !$limiter->tooManyAttempts('login:atlas', 5));

    $test->assert('clés indépendantes', $limiter->attempts('login:autre') === 0);
};
