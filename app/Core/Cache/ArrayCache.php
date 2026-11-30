<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Cache;

/** Cache en mémoire, limité au cycle de la requête. Utilisé par les tests. */
final class ArrayCache implements CacheInterface
{
    /** @var array<string, array{value: mixed, expires: int}> */
    private array $store = [];

    public function get(string $key, mixed $default = null): mixed
    {
        $entry = $this->store[$key] ?? null;

        if ($entry === null) {
            return $default;
        }

        if ($entry['expires'] !== 0 && $entry['expires'] < time()) {
            unset($this->store[$key]);

            return $default;
        }

        return $entry['value'];
    }

    public function put(string $key, mixed $value, int $ttl = 0): bool
    {
        // Seul 0 signifie « sans expiration » ; une durée négative expire
        // immédiatement (voir FileCache::expiryFor()).
        $expires = match (true) {
            $ttl > 0 => time() + $ttl,
            $ttl < 0 => time() - 1,
            default => 0,
        };

        $this->store[$key] = ['value' => $value, 'expires' => $expires];

        return true;
    }

    public function has(string $key): bool
    {
        return $this->get($key, $this) !== $this;
    }

    public function forget(string $key): bool
    {
        unset($this->store[$key]);

        return true;
    }

    public function flush(): bool
    {
        $this->store = [];

        return true;
    }

    public function remember(string $key, int $ttl, callable $callback): mixed
    {
        $value = $this->get($key, $this);

        if ($value !== $this) {
            return $value;
        }

        $value = $callback();
        $this->put($key, $value, $ttl);

        return $value;
    }

    public function increment(string $key, int $amount = 1, int $ttl = 0): int
    {
        $value = (int) $this->get($key, 0) + $amount;
        $this->put($key, $value, $ttl);

        return $value;
    }
}
