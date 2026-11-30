<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Torznab;

/**
 * Critères d'une recherche Torznab, une fois traduits du HTTP.
 *
 * Radarr et Sonarr envoient leurs paramètres à plat dans l'URL. Les réunir
 * dans un objet évite de promener huit arguments entre le contrôleur, le
 * service et le repository, et donne un endroit unique où répondre à la
 * question « cette requête est-elle une synchronisation RSS ? ».
 *
 * L'objet est immuable : une requête décrit un appel, elle ne se modifie pas.
 */
final class TorznabQuery
{
    /**
     * `hideAdult` reprend la préférence du porteur du jeton : l'API doit
     * respecter ce qu'il a choisi sur le site, pas exposer tout le catalogue
     * parce que la demande vient d'un logiciel tiers.
     *
     * @param list<string> $categorySlugs Catégories du site, déjà traduites.
     */
    public function __construct(
        public readonly string $search = '',
        public readonly ?int $tmdbId = null,
        public readonly ?string $imdbId = null,
        public readonly ?int $tvdbId = null,
        public readonly ?int $season = null,
        public readonly ?int $episode = null,
        public readonly array $categorySlugs = [],
        public readonly int $limit = 50,
        public readonly int $offset = 0,
        public readonly bool $hideAdult = false,
    ) {
    }

    /**
     * Aucun critère : c'est la synchronisation RSS.
     *
     * Sonarr et Radarr appellent l'indexeur sans le moindre paramètre, toutes
     * les quinze minutes, pour découvrir les nouveautés. Cet appel doit
     * renvoyer les dernières publications — c'est le mode de fonctionnement
     * principal, pas un cas dégradé.
     */
    public function isRssSync(): bool
    {
        return $this->search === ''
            && $this->tmdbId === null
            && $this->imdbId === null
            && $this->tvdbId === null
            && $this->season === null
            && $this->episode === null;
    }

    /**
     * Motifs de titre correspondant à la saison et à l'épisode demandés.
     *
     * Le site ne stocke ni saison ni épisode : l'information ne vit que dans
     * le nom de la release. On reconstitue donc les notations courantes plutôt
     * que de renvoyer toute la série et de laisser Sonarr trier — un titre
     * qu'il ne sait pas analyser lui ferait manquer l'épisode.
     *
     * Saison seule → `S02`, `Saison 2`, `Season 2`, y compris les coffrets.
     * Saison + épisode → `S02E05`, `2x05`.
     *
     * @return list<string> Motifs pour un LIKE, sans les jokers englobants.
     */
    public function titlePatterns(): array
    {
        if ($this->season === null) {
            return [];
        }

        $s2 = str_pad((string) $this->season, 2, '0', STR_PAD_LEFT);

        if ($this->episode === null) {
            return [
                'S' . $s2,
                'Saison ' . $this->season,
                'Season ' . $this->season,
            ];
        }

        $e2 = str_pad((string) $this->episode, 2, '0', STR_PAD_LEFT);

        return [
            'S' . $s2 . 'E' . $e2,
            $this->season . 'x' . $e2,
        ];
    }
}
