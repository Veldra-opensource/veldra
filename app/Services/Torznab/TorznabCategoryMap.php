<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Torznab;

/**
 * Correspondance entre les catégories du site et les codes Newznab.
 *
 * Torznab (Radarr, Sonarr) filtre par codes numériques à quatre chiffres.
 * Le site n'a pas vocation à reproduire tout le catalogue Newznab : on
 * déclare les grandes familles que Radarr et Sonarr interrogent, et on les
 * mappe aux slugs du site. Un même code peut couvrir plusieurs slugs (ex.
 * 2000 → « films » et ses sous-catégories futures).
 *
 * Les codes non listés ici ne sont pas reconnus : la recherche ignore le
 * filtre de catégorie plutôt que de renvoyer zéro résultat — le site doit
 * toujours répondre.
 */
final class TorznabCategoryMap
{
    /** @var array<int, list<string>> Code Newznab → slugs de catégories du site. */
    private const MAP = [
        // Films
        2000 => ['films'],
        2010 => ['films'],
        2020 => ['films'],
        2030 => ['films'],
        2040 => ['films'],
        2050 => ['films'],
        2060 => ['films'],
        2070 => ['films'],
        2045 => ['films'],

        // Séries TV
        5000 => ['series'],
        5010 => ['series'],
        5020 => ['series'],
        5030 => ['series'],
        5040 => ['series'],
        5050 => ['series'],
        5060 => ['series'],
        5070 => ['series'],
        5080 => ['series'],
        5045 => ['series'],

        // Musique
        3000 => ['musique'],
        3010 => ['musique'],
        3020 => ['musique'],
        3030 => ['musique'],
        3040 => ['musique'],

        // Jeux
        1000 => ['jeux-video'],
        1010 => ['jeux-video'],
        1020 => ['jeux-video'],
        1030 => ['jeux-video'],
        1040 => ['jeux-video'],

        // Logiciels
        4000 => ['logiciels'],
        4010 => ['logiciels'],
        4020 => ['logiciels'],
        4030 => ['logiciels'],
        4040 => ['logiciels'],
        4050 => ['jeux-video'],

        // Livres
        7000 => ['livres-bd'],
        7010 => ['livres-bd'],
        7020 => ['livres-bd'],
        7030 => ['livres-bd'],

        // XXX
        6000 => ['xxx'],
        6010 => ['xxx'],
        6020 => ['xxx'],
        6030 => ['xxx'],
        6040 => ['xxx'],
    ];

    /**
     * Slugs de catégories du site correspondant à un code Newznab.
     *
     * @return list<string>
     */
    public static function slugsForCode(int $code): array
    {
        return self::MAP[$code] ?? [];
    }

    /**
     * Code Newznab principal pour un slug de catégorie du site.
     */
    public static function codeForSlug(string $slug): int
    {
        foreach (self::MAP as $code => $slugs) {
            if (in_array($slug, $slugs, true)) {
                return $code;
            }
        }

        return 0;
    }

    /**
     * Tous les codes Newznab connus, pour la déclaration de capacités.
     *
     * @return list<int>
     */
    public static function allCodes(): array
    {
        return array_keys(self::MAP);
    }

    /**
     * Catégories Newznab pour le document de capacités (caps).
     *
     * Les sous-catégories comptent autant que les grandes familles : Radarr
     * n'interroge pas « 2000 » mais « 2010, 2020, 2030… », et Sonarr fait de
     * même avec 5000. Ne déclarer que les racines l'oblige à deviner, et il
     * finit par ne rien cocher du tout dans son écran de configuration.
     *
     * @return list<array{id: int, name: string, subcats: list<array{id: int, name: string}>}>
     */
    public static function capsCategories(): array
    {
        return [
            ['id' => 1000, 'name' => 'Console', 'subcats' => [
                ['id' => 1010, 'name' => 'Console/NDS'],
                ['id' => 1020, 'name' => 'Console/PSP'],
                ['id' => 1030, 'name' => 'Console/Wii'],
                ['id' => 1040, 'name' => 'Console/XBox'],
            ]],
            ['id' => 2000, 'name' => 'Movies', 'subcats' => [
                ['id' => 2010, 'name' => 'Movies/Foreign'],
                ['id' => 2020, 'name' => 'Movies/Other'],
                ['id' => 2030, 'name' => 'Movies/SD'],
                ['id' => 2040, 'name' => 'Movies/HD'],
                ['id' => 2045, 'name' => 'Movies/UHD'],
                ['id' => 2050, 'name' => 'Movies/BluRay'],
                ['id' => 2060, 'name' => 'Movies/3D'],
                ['id' => 2070, 'name' => 'Movies/DVD'],
            ]],
            ['id' => 3000, 'name' => 'Audio', 'subcats' => [
                ['id' => 3010, 'name' => 'Audio/MP3'],
                ['id' => 3020, 'name' => 'Audio/Video'],
                ['id' => 3030, 'name' => 'Audio/Audiobook'],
                ['id' => 3040, 'name' => 'Audio/Lossless'],
            ]],
            ['id' => 4000, 'name' => 'PC', 'subcats' => [
                ['id' => 4010, 'name' => 'PC/0day'],
                ['id' => 4020, 'name' => 'PC/ISO'],
                ['id' => 4030, 'name' => 'PC/Mac'],
                ['id' => 4040, 'name' => 'PC/Mobile-Other'],
                ['id' => 4050, 'name' => 'PC/Games'],
            ]],
            ['id' => 5000, 'name' => 'TV', 'subcats' => [
                ['id' => 5020, 'name' => 'TV/Foreign'],
                ['id' => 5030, 'name' => 'TV/SD'],
                ['id' => 5040, 'name' => 'TV/HD'],
                ['id' => 5045, 'name' => 'TV/UHD'],
                ['id' => 5050, 'name' => 'TV/Other'],
                ['id' => 5060, 'name' => 'TV/Sport'],
                ['id' => 5070, 'name' => 'TV/Anime'],
                ['id' => 5080, 'name' => 'TV/Documentary'],
            ]],
            ['id' => 6000, 'name' => 'XXX', 'subcats' => [
                ['id' => 6010, 'name' => 'XXX/DVD'],
                ['id' => 6020, 'name' => 'XXX/WMV'],
                ['id' => 6030, 'name' => 'XXX/XviD'],
                ['id' => 6040, 'name' => 'XXX/x264'],
            ]],
            ['id' => 7000, 'name' => 'Books', 'subcats' => [
                ['id' => 7010, 'name' => 'Books/Mags'],
                ['id' => 7020, 'name' => 'Books/EBook'],
                ['id' => 7030, 'name' => 'Books/Comics'],
            ]],
        ];
    }

}