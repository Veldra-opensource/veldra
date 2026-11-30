<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Validation;

/**
 * Règles de validation et messages associés.
 *
 * Séparées du Validator pour que l'ajout d'une règle ne touche pas au moteur.
 * Les messages sont compréhensibles par l'utilisateur final (UI.md : « toujours
 * expliquer les erreurs »).
 */
final class Rules
{
    /**
     * @param array<string, mixed> $data Jeu complet, pour les règles comparatives.
     */
    public static function check(string $rule, mixed $value, ?string $parameter, array $data = []): bool
    {
        return match ($rule) {
            'required' => $value !== null && $value !== '' && $value !== [],
            'string' => is_string($value),
            'integer' => is_int($value) || (is_string($value) && ctype_digit(ltrim($value, '-'))),
            'numeric' => is_numeric($value),
            'boolean' => in_array($value, [true, false, 0, 1, '0', '1'], true),
            'min' => self::size($value) >= (float) $parameter,
            'max' => self::size($value) <= (float) $parameter,
            'between' => self::between($value, $parameter),
            'range' => self::range($value, $parameter),
            'alpha' => is_string($value) && preg_match('/^[\p{L}]+$/u', $value) === 1,
            'alpha_num' => is_string($value) && preg_match('/^[\p{L}\p{N}]+$/u', $value) === 1,
            'alpha_dash' => is_string($value) && preg_match('/^[\p{L}\p{N}_-]+$/u', $value) === 1,
            'regex' => is_string($value) && $parameter !== null && preg_match($parameter, $value) === 1,
            'in' => in_array((string) $value, explode(',', (string) $parameter), true),
            'not_in' => !in_array((string) $value, explode(',', (string) $parameter), true),
            'confirmed' => self::confirmed($value, $parameter, $data),
            'same' => isset($data[$parameter]) && $data[$parameter] === $value,
            'different' => !isset($data[$parameter]) || $data[$parameter] !== $value,
            'url' => is_string($value) && filter_var($value, FILTER_VALIDATE_URL) !== false,

            // Le site ne collecte aucune adresse pour ses comptes ; celle-ci
            // sert uniquement aux demandes d'aide, où elle est le seul moyen de
            // répondre. La validation reste volontairement permissive : refuser
            // une adresse valide parce qu'elle sort de l'ordinaire ferait plus
            // de dégâts que d'accepter une adresse fantaisiste, que le staff
            // verra bien à la première réponse sans écho.
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'date' => is_string($value) && strtotime($value) !== false,
            'accepted' => in_array($value, ['yes', 'on', '1', 1, true, 'true'], true),
            default => true,
        };
    }

    public static function message(string $rule, string $field, ?string $parameter): string
    {
        $name = self::label($field);

        return match ($rule) {
            'required' => "Le champ {$name} est obligatoire.",
            'string' => "Le champ {$name} doit être du texte.",
            'integer' => "Le champ {$name} doit être un nombre entier.",
            'numeric' => "Le champ {$name} doit être un nombre.",
            'boolean' => "Le champ {$name} doit valoir vrai ou faux.",
            'min' => "Le champ {$name} est trop court ou trop petit (minimum {$parameter}).",
            'max' => "Le champ {$name} est trop long ou trop grand (maximum {$parameter}).",
            'between' => "Le champ {$name} doit être compris entre {$parameter}.",
            'range' => "Le champ {$name} doit être compris entre {$parameter}.",
            'alpha' => "Le champ {$name} ne peut contenir que des lettres.",
            'alpha_num' => "Le champ {$name} ne peut contenir que des lettres et des chiffres.",
            'alpha_dash' => "Le champ {$name} ne peut contenir que des lettres, chiffres, tirets et underscores.",
            'regex' => "Le champ {$name} n'est pas au format attendu.",
            'in' => "La valeur du champ {$name} n'est pas autorisée.",
            'not_in' => "La valeur du champ {$name} n'est pas autorisée.",
            'confirmed' => "La confirmation du champ {$name} ne correspond pas.",
            'same' => "Le champ {$name} doit correspondre au champ " . self::label((string) $parameter) . '.',
            'different' => "Le champ {$name} doit être différent du champ " . self::label((string) $parameter) . '.',
            'url' => "Le champ {$name} doit être une adresse valide.",
            'email' => "Le champ {$name} doit être une adresse email valide.",
            'date' => "Le champ {$name} doit être une date valide.",
            'accepted' => "Vous devez accepter {$name}.",
            default => "Le champ {$name} est invalide.",
        };
    }

    /**
     * Taille de la valeur, au sens de min / max / between.
     *
     * Pour une chaîne, c'est toujours sa **longueur**, même si elle ne contient
     * que des chiffres : les entrées d'un formulaire arrivent toutes sous forme
     * de chaînes, et « max:255 » sur un mot de passe doit borner sa longueur,
     * pas sa valeur numérique. Pour borner une valeur, utiliser `range`.
     */
    private static function size(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_array($value)) {
            return (float) count($value);
        }

        return (float) mb_strlen((string) $value);
    }

    private static function between(mixed $value, ?string $parameter): bool
    {
        [$min, $max] = array_pad(explode(',', (string) $parameter, 2), 2, null);
        $size = self::size($value);

        return $size >= (float) $min && $size <= (float) $max;
    }

    /**
     * Borne la valeur numérique, indépendamment de sa longueur.
     *
     * Nécessaire pour le code secret, dont FEATURES.md fixe l'intervalle
     * 0 à 100000000.
     */
    private static function range(mixed $value, ?string $parameter): bool
    {
        if (!is_numeric($value)) {
            return false;
        }

        [$min, $max] = array_pad(explode(',', (string) $parameter, 2), 2, null);
        $number = (float) $value;

        return $number >= (float) $min && $number <= (float) $max;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function confirmed(mixed $value, ?string $parameter, array $data): bool
    {
        $field = $parameter ?? '';

        return isset($data[$field]) && $data[$field] === $value;
    }

    private static function label(string $field): string
    {
        return str_replace('_', ' ', $field);
    }
}
