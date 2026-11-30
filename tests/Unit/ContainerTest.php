<?php

declare(strict_types=1);

use AtlasTorrent\Core\Cache\ArrayCache;
use AtlasTorrent\Core\Cache\CacheInterface;
use AtlasTorrent\Core\Container;
use AtlasTorrent\Core\Exceptions\ContainerException;
use AtlasTorrent\Core\Security\RateLimiter;

return static function (TestRunner $test): void {
    $test->suite('Container');

    $container = new Container();
    $container->singleton(CacheInterface::class, static fn (): CacheInterface => new ArrayCache());

    $test->assert(
        'singleton retourne toujours la même instance',
        $container->make(CacheInterface::class) === $container->make(CacheInterface::class),
    );

    $container->bind(ArrayCache::class, static fn (): ArrayCache => new ArrayCache());
    $test->assert(
        'bind retourne une nouvelle instance à chaque résolution',
        $container->make(ArrayCache::class) !== $container->make(ArrayCache::class),
    );

    $test->assert(
        'autowiring résout les dépendances par type',
        $container->make(RateLimiter::class) instanceof RateLimiter,
    );

    $test->throws(
        'interface non liée lève une ContainerException',
        ContainerException::class,
        static fn () => (new Container())->make(CacheInterface::class),
    );
};
