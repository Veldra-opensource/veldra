<?php

declare(strict_types=1);

namespace AtlasTorrent\Support;

/**
 * Filtres de catalogue portés par l'URL, partagés entre le catalogue classique,
 * la recherche avancée et l'API : une seule écriture de la validation, un seul
 * comportement.
 */
final class TorrentRequestFilters
{
    /** Nombre de Go dans un octet — le formulaire travaille en Go. */
    private const OCTETS_PAR_GO = 1073741824;

    /**
     * Périodes de mise en ligne proposées par le catalogue, en heures.
     *
     * Une liste fermée plutôt qu'une durée libre : l'URL reste lisible et
     * partageable, et rien d'autre que ces valeurs n'atteint la requête.
     */
    public const PERIODS = ['24h' => 24, '7j' => 168];

    /** Tris acceptés par le catalogue et la recherche, le premier servant de défaut. */
    public const SORTS = ['recent', 'seeders', 'leechers', 'size', 'name'];

    /**
     * Tri demandé (`?tri=leechers`), ramené au tri par défaut s'il est inconnu.
     */
    public static function sort(string $valeur): string
    {
        return in_array($valeur, self::SORTS, true) ? $valeur : self::SORTS[0];
    }

    /**
     * Filtres d'attributs portés par l'URL : `?attr[resolution][]=1080p`.
     *
     * Seule la forme est vérifiée ici ; l'existence des slugs est tranchée par
     * la base, qui écarte silencieusement ce qu'elle ne connaît pas.
     *
     * @param array<string, mixed> $brut
     * @return array<string, array<int, string>>
     */
    public static function attributeFilters(array $brut): array
    {
        $filtres = [];

        foreach ($brut as $groupe => $valeurs) {
            if (!is_string($groupe) || $groupe === '') {
                continue;
            }

            $propres = array_values(array_filter(
                array_map(static fn (mixed $v): string => is_string($v) ? $v : '', (array) $valeurs),
                static fn (string $v): bool => $v !== '',
            ));

            if ($propres !== []) {
                $filtres[$groupe] = array_slice($propres, 0, 20);
            }
        }

        return array_slice($filtres, 0, 15, true);
    }

    /**
     * Période de mise en ligne demandée (`?periode=24h`), ou null si absente
     * ou inconnue.
     */
    public static function period(string $valeur): ?string
    {
        return array_key_exists($valeur, self::PERIODS) ? $valeur : null;
    }

    /**
     * Filtres avancés validés, prêts pour le repository.
     *
     * Chaque clé n'est présente que quand le filtre est exploitable : le
     * repository se borne à traduire la clé en clause SQL.
     *
     * @param array<string, string|list<string>> $inputs
     * @return array<string, int|string|list<string>>
     */
    public static function advancedFilters(array $inputs): array
    {
        $filtres = [];

        $tailleMin = self::gigabytesToBytes((string) ($inputs['taille_min'] ?? ''));
        $tailleMax = self::gigabytesToBytes((string) ($inputs['taille_max'] ?? ''));

        if ($tailleMin !== null) {
            $filtres['size_min'] = $tailleMin;
        }

        if ($tailleMax !== null) {
            $filtres['size_max'] = $tailleMax;
        }

        $ajouteApres = self::dateToBound((string) ($inputs['ajoute_apres'] ?? ''), true);

        if ($ajouteApres !== null) {
            $filtres['added_from'] = $ajouteApres;
        }

        $ajouteAvant = self::dateToBound((string) ($inputs['ajoute_avant'] ?? ''), false);

        if ($ajouteAvant !== null) {
            $filtres['added_to'] = $ajouteAvant;
        }

        $seedeursMin = self::boundedInt((string) ($inputs['seedeurs_min'] ?? ''), 0, 1_000_000);

        if ($seedeursMin !== null) {
            $filtres['seeders_min'] = $seedeursMin;
        }

        $uploader = trim((string) ($inputs['uploader'] ?? ''));

        if ($uploader !== '' && mb_strlen($uploader) <= 255) {
            $filtres['uploader'] = $uploader;
        }

        $tags = self::tagSlugs($inputs['tags'] ?? []);

        if ($tags !== []) {
            $filtres['tags'] = $tags;
        }

        return $filtres;
    }

    /**
     * Convertit une valeur en Go en octets, ou null si elle n'est pas un
     * nombre positif raisonnable.
     */
    public static function gigabytesToBytes(string $valeur): ?int
    {
        if ($valeur === '' || !is_numeric($valeur)) {
            return null;
        }

        $go = (float) $valeur;

        if ($go < 0 || $go > 1_000_000) {
            return null;
        }

        return (int) round($go * self::OCTETS_PAR_GO);
    }

    /**
     * Convertit une date (YYYY-MM-DD) en borne de la journée.
     *
     * La borne basse commence à minuit, la haute finit à 23:59:59 : une
     * recherche sur une journée englobe les deux extrémités.
     */
    public static function dateToBound(string $valeur, bool $debut): ?string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);

        if ($date === false || $date->format('Y-m-d') !== $valeur) {
            return null;
        }

        return $debut
            ? $date->format('Y-m-d 00:00:00')
            : $date->format('Y-m-d 23:59:59');
    }

    /**
     * Entier borné, ou null si la valeur n'en est pas un.
     */
    public static function boundedInt(string $valeur, int $min, int $max): ?int
    {
        if ($valeur === '' || preg_match('/^\d+$/', $valeur) !== 1) {
            return null;
        }

        $entier = (int) $valeur;

        if ($entier < $min || $entier > $max) {
            return null;
        }

        return $entier;
    }

    /**
     * Slugs de tags sélectionnés, nettoyés et bornés.
     *
     * @param mixed $brut
     * @return list<string>
     */
    public static function tagSlugs(mixed $brut): array
    {
        if (!is_array($brut)) {
            return [];
        }

        $slugs = [];

        foreach ($brut as $valeur) {
            if (!is_string($valeur)) {
                continue;
            }

            $slug = trim($valeur);

            // Un slug inconnu est écarté par la base, mais autant ne pas
            // laisser des valeurs exotiques encombrer l'URL du formulaire.
            if ($slug !== '' && mb_strlen($slug) <= 60 && preg_match('/^[\p{L}\p{N}._-]+$/u', $slug) === 1) {
                $slugs[] = $slug;
            }

            if (count($slugs) >= 20) {
                break;
            }
        }

        return $slugs;
    }
}
