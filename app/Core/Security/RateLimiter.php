<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Security;

use AtlasTorrent\Core\Cache\CacheInterface;

/**
 * Limitation de tentatives (protection brute force, SECURITY.md).
 *
 * Le compteur est indexé par une clé **hachée** : la clé brute peut contenir un
 * pseudo, mais rien d'identifiant ne doit se retrouver dans le cache. La fenêtre
 * n'est pas repoussée par les tentatives successives, sinon un attaquant
 * maintiendrait sa propre cible bloquée indéfiniment.
 */
final class RateLimiter
{
    public function __construct(private readonly CacheInterface $cache)
    {
    }

    public function tooManyAttempts(string $key, int $maxAttempts): bool
    {
        return $this->attempts($key) >= $maxAttempts;
    }

    /**
     * @param int $decaySeconds Durée de la fenêtre de comptage.
     * @return int Nombre de tentatives après incrément.
     */
    public function hit(string $key, int $decaySeconds): int
    {
        return $this->cache->increment($this->normalize($key), 1, $decaySeconds);
    }

    public function attempts(string $key): int
    {
        return (int) $this->cache->get($this->normalize($key), 0);
    }

    public function remaining(string $key, int $maxAttempts): int
    {
        return max(0, $maxAttempts - $this->attempts($key));
    }

    /**
     * Remet le compteur à zéro — à appeler après une authentification réussie.
     */
    public function clear(string $key): void
    {
        $this->cache->forget($this->normalize($key));
    }

    private function normalize(string $key): string
    {
        return 'ratelimit:' . hash('sha256', $key);
    }
}
