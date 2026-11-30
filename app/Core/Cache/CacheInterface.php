<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Cache;

/**
 * Contrat de cache.
 *
 * Le cache sert à réduire les requêtes SQL et accélérer le rendu. Il ne doit
 * jamais servir de stockage durable : toute entrée peut disparaître à tout moment.
 */
interface CacheInterface
{
    public function get(string $key, mixed $default = null): mixed;

    /** @param int $ttl Durée de vie en secondes ; 0 = sans expiration. */
    public function put(string $key, mixed $value, int $ttl = 0): bool;

    public function has(string $key): bool;

    public function forget(string $key): bool;

    public function flush(): bool;

    /**
     * Retourne la valeur en cache, ou l'y place après l'avoir calculée.
     *
     * @param callable(): mixed $callback
     */
    public function remember(string $key, int $ttl, callable $callback): mixed;

    /** @return int La nouvelle valeur du compteur. */
    public function increment(string $key, int $amount = 1, int $ttl = 0): int;
}
