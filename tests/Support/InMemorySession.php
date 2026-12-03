<?php

declare(strict_types=1);

use AtlasTorrent\Core\Session\SessionStore;

/**
 * Session en mémoire.
 *
 * L'implémentation réelle s'appuie sur $_SESSION et les cookies, indisponibles
 * en CLI. Ce double satisfait le même contrat.
 */
final class InMemorySession implements SessionStore
{
    /** @var array<string, mixed> */
    private array $data = [];

    /** @var array<string, mixed> */
    private array $flash = [];

    public function start(): void
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function put(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function has(string $key): bool
    {
        return isset($this->data[$key]);
    }

    public function forget(string $key): void
    {
        unset($this->data[$key]);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    public function flash(string $key, mixed $value): void
    {
        $this->flash[$key] = $value;
    }

    public function getFlash(string $key, mixed $default = null): mixed
    {
        return $this->flash[$key] ?? $default;
    }

    public function hasFlash(string $key): bool
    {
        return isset($this->flash[$key]);
    }

    public function regenerate(): void
    {
        $this->data = [];
    }

    public function destroy(): void
    {
        $this->data = [];
        $this->flash = [];
    }

    public function flush(): void
    {
        $this->data = [];
        $this->flash = [];
    }

    public function id(): string
    {
        return 'test-session';
    }
}
