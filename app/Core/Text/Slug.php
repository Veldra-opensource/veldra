<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Text;

/**
 * Slugification sans dépendance externe.
 *
 * Les slugs servent d'identifiants d'URL (catégories, teams) : ils sont
 * toujours produits ici, jamais acceptés tels quels de l'utilisateur.
 */
final class Slug
{
    /** Lettres accentuées françaises, translittérées en minuscules. */
    private const TRANSLIT = [
        'à' => 'a', 'â' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i',
        'ô' => 'o', 'ö' => 'o',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n', 'ÿ' => 'y',
        'œ' => 'oe', 'æ' => 'ae',
    ];

    public static function make(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = strtr($value, self::TRANSLIT);
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? $value;

        $slug = trim((string) $value, '-');

        return $slug !== '' ? $slug : 'sans-nom';
    }
}
