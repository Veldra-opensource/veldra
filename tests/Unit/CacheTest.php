<?php

declare(strict_types=1);

use AtlasTorrent\Core\Cache\ArrayCache;
use AtlasTorrent\Core\Cache\CacheInterface;
use AtlasTorrent\Core\Cache\FileCache;

return static function (TestRunner $test): void {
    $drivers = [
        'ArrayCache' => new ArrayCache(),
        'FileCache' => new FileCache(sys_get_temp_dir() . '/atlas-tests-' . getmypid()),
    ];

    foreach ($drivers as $name => $cache) {
        /** @var CacheInterface $cache */
        $test->suite("Cache — {$name}");

        $cache->put('cle', ['a' => 1], 60);
        $test->same('écriture puis lecture', ['a' => 1], $cache->get('cle'));
        $test->assert('has() sur entrée présente', $cache->has('cle'));

        $cache->forget('cle');
        $test->assert('forget() supprime', !$cache->has('cle'));
        $test->same('valeur par défaut si absent', 'défaut', $cache->get('absent', 'défaut'));

        // Une durée négative provient d'un calcul de temps restant déjà écoulé :
        // elle doit expirer immédiatement, jamais devenir éternelle.
        $cache->put('expiree', 'v', -1);
        $test->same('durée de vie négative expire aussitôt', null, $cache->get('expiree'));

        $cache->put('eternelle', 'v', 0);
        $test->same('durée de vie nulle = sans expiration', 'v', $cache->get('eternelle'));

        $test->same(
            'remember() ne calcule qu\'une fois',
            'calculé',
            $cache->remember('memo', 60, static fn (): string => 'calculé')
                === $cache->remember('memo', 60, static fn (): string => 'autre') ? 'calculé' : 'recalculé',
        );

        $cache->flush();
        $test->assert('flush() vide le cache', !$cache->has('eternelle'));
    }
};
