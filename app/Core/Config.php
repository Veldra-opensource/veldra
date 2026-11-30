<?php

declare(strict_types=1);

namespace AtlasTorrent\Core;

/**
 * Dépôt de configuration centralisé.
 *
 * Charge tous les fichiers de config/ et les expose en notation pointée
 * ("database.connections.web.host"). Aucune valeur ne doit être codée en dur
 * ailleurs dans l'application (ARCHITECTURE.md).
 */
final class Config
{
    /** @var array<string, mixed> */
    private array $items = [];

    public function __construct(private readonly string $path)
    {
    }

    public function load(): void
    {
        foreach (glob($this->path . '/*.php') ?: [] as $file) {
            $this->items[basename($file, '.php')] = require $file;
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->items;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value;
    }

    public function has(string $key): bool
    {
        return $this->get($key, $this) !== $this;
    }

    /**
     * Surcharge en mémoire — réservée aux tests et au bootstrap.
     */
    public function set(string $key, mixed $value): void
    {
        $segments = explode('.', $key);
        $target = &$this->items;

        foreach ($segments as $segment) {
            if (!isset($target[$segment]) || !is_array($target[$segment])) {
                $target[$segment] = [];
            }

            $target = &$target[$segment];
        }

        $target = $value;
    }
}
