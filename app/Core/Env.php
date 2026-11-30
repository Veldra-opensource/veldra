<?php

declare(strict_types=1);

namespace AtlasTorrent\Core;

use RuntimeException;

/**
 * Chargeur de variables d'environnement.
 *
 * Les secrets ne vivent jamais dans le code (SECURITY.md) : ils sont lus depuis
 * un fichier .env non versionné, et exposés uniquement via cette classe.
 */
final class Env
{
    /** @var array<string, string> */
    private static array $variables = [];

    private static bool $loaded = false;

    public static function load(string $path): void
    {
        if (self::$loaded) {
            return;
        }

        self::$loaded = true;

        if (!is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        foreach ($lines ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $parts = explode('=', $line, 2);

            if (count($parts) !== 2) {
                continue;
            }

            self::$variables[trim($parts[0])] = self::unquote(trim($parts[1]));
        }
    }

    public static function get(string $key, string|int|bool|null $default = null): string|int|bool|null
    {
        $value = self::$variables[$key] ?? getenv($key);

        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        return self::cast((string) $value);
    }

    /**
     * Variable obligatoire : l'absence est une erreur de déploiement, pas un cas nominal.
     */
    public static function require(string $key): string
    {
        $value = self::get($key);

        if ($value === null || $value === '') {
            throw new RuntimeException("Variable d'environnement manquante : {$key}");
        }

        return (string) $value;
    }

    private static function cast(string $value): string|int|bool|null
    {
        return match (strtolower($value)) {
            'true' => true,
            'false' => false,
            'null', '' => null,
            default => ctype_digit($value) ? (int) $value : $value,
        };
    }

    private static function unquote(string $value): string
    {
        if (strlen($value) >= 2) {
            $first = $value[0];

            if (($first === '"' || $first === "'") && str_ends_with($value, $first)) {
                return substr($value, 1, -1);
            }
        }

        return $value;
    }
}
