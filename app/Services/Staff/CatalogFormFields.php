<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Exceptions\ForbiddenException;

/**
 * Lecture et validation des champs communs aux formulaires du catalogue
 * (nom obligatoire, slug, position, cases à cocher, champs facultatifs).
 */
final class CatalogFormFields
{
    private const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /**
     * @param array<string, mixed> $data
     */
    public function requiredName(array $data, int $max, string $label): string
    {
        $name = mb_substr(trim((string) ($data['name'] ?? '')), 0, $max);

        if ($name === '') {
            throw new ForbiddenException(sprintf('Le %s est obligatoire.', $label));
        }

        return $name;
    }

    /**
     * Génère le slug depuis le nom si le champ est vide, sinon le valide.
     */
    public function slug(mixed $provided, string $name): string
    {
        $candidate = trim((string) ($provided ?? ''));

        if ($candidate === '') {
            $candidate = self::slugify($name);
        }

        if (!preg_match(self::SLUG_PATTERN, $candidate)) {
            throw new ForbiddenException('Le slug ne peut contenir que minuscules, chiffres et tirets.');
        }

        return mb_substr($candidate, 0, 60);
    }

    /**
     * « Résolution 4K » → « resolution-4k ».
     */
    private static function slugify(string $text): string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);

        if ($ascii === false) {
            $ascii = $text;
        }

        $slug = preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($ascii)) ?? '';

        return trim($slug, '-');
    }

    /**
     * @param array<string, mixed> $data
     */
    public function position(array $data): int
    {
        return max(0, (int) ($data['position'] ?? 100));
    }

    public function bool(mixed $value): bool
    {
        return $value === true
            || $value === 1
            || $value === '1'
            || $value === 'on'
            || $value === 'true';
    }

    public function nullableId(mixed $value): ?int
    {
        $id = (int) $value;

        return $id > 0 ? $id : null;
    }

    public function nullableString(mixed $value, int $max): ?string
    {
        $text = mb_substr(trim((string) ($value ?? '')), 0, $max);

        return $text === '' ? null : $text;
    }
}
