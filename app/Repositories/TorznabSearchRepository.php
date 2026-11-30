<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;
use AtlasTorrent\Services\Torznab\TorznabQuery;

/**
 * Recherche des torrents pour l'API Torznab.
 *
 * Séparé de TorrentRepository : le catalogue du site et l'indexeur que
 * consultent Radarr et Sonarr n'ont ni les mêmes critères, ni le même tri,
 * ni les mêmes colonnes. Les mélanger aurait encore allongé un fichier qui
 * dépasse déjà largement la taille tenable.
 *
 * Toutes les valeurs passent par des paramètres liés. Les prepared statements
 * ne sont pas émulés : un paramètre nommé ne peut donc servir qu'une seule
 * fois dans une requête, d'où les suffixes sur les noms réutilisés.
 */
final class TorznabSearchRepository extends Repository
{
    protected string $table = 'torrents';

    /**
     * Colonnes attendues par la sérialisation Torznab.
     *
     * `freeleech_until` accompagne `is_freeleech` : Radarr et Sonarr ont
     * besoin de savoir si le torrent est gratuit *maintenant*, pas s'il l'a
     * été un jour.
     */
    private const COLUMNS = 't.`id`, t.`title`, t.`info_hash`, t.`size_bytes`,
        t.`file_count`, t.`seeders`, t.`leechers`, t.`times_completed`,
        t.`is_freeleech`, t.`freeleech_until`, t.`is_exclusive`, t.`created_at`,
        t.`tmdb_id`, t.`imdb_id`, t.`tvdb_id`,
        c.`slug` AS `category_slug`, c.`name` AS `category_name`';

    private const FROM = ' FROM `torrents` t
        JOIN `torrent_categories` c ON c.`id` = t.`category_id`';

    /**
     * Résultats d'une recherche, page courante uniquement.
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(TorznabQuery $query): array
    {
        [$where, $bindings] = $this->conditions($query);

        return $this->connection->select(
            'SELECT ' . self::COLUMNS . self::FROM
            . ' WHERE ' . $where
            . ' ORDER BY t.`created_at` DESC, t.`id` DESC'
            . ' LIMIT ' . max(1, $query->limit)
            . ' OFFSET ' . max(0, $query->offset),
            $bindings,
        );
    }

    /**
     * Nombre total de résultats, toutes pages confondues.
     *
     * Torznab attend cette valeur dans l'attribut `total` de la réponse :
     * sans elle, Radarr et Sonarr ne savent pas s'il reste des pages.
     */
    public function total(TorznabQuery $query): int
    {
        [$where, $bindings] = $this->conditions($query);

        return (int) $this->connection->scalar(
            'SELECT COUNT(*)' . self::FROM . ' WHERE ' . $where,
            $bindings,
        );
    }

    /**
     * Clause WHERE commune à la recherche et au comptage.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function conditions(TorznabQuery $query): array
    {
        $where = ["t.`status` = 'active'"];
        $bindings = [];

        // Identifiants externes et titre sont alternatifs : un torrent dont
        // l'IMDB n'a pas été renseigné à la publication doit rester trouvable
        // par son nom. Les exiger ensemble le rendrait invisible.
        $match = [];

        if ($query->tmdbId !== null) {
            $match[] = 't.`tmdb_id` = :tmdb';
            $bindings['tmdb'] = $query->tmdbId;
        }

        if ($query->imdbId !== null) {
            $match[] = 't.`imdb_id` = :imdb';
            $bindings['imdb'] = $query->imdbId;
        }

        if ($query->tvdbId !== null) {
            $match[] = 't.`tvdb_id` = :tvdb';
            $bindings['tvdb'] = $query->tvdbId;
        }

        if ($query->search !== '') {
            $like = '%' . addcslashes($query->search, '\\%_') . '%';
            $match[] = '(t.`title` LIKE :search1 OR t.`description` LIKE :search2)';
            $bindings['search1'] = $like;
            $bindings['search2'] = $like;
        }

        if ($match !== []) {
            $where[] = '(' . implode(' OR ', $match) . ')';
        }

        // La saison et l'épisode restreignent *en plus* du reste : Sonarr
        // demande « cette série, cet épisode », pas l'un ou l'autre.
        $patterns = $query->titlePatterns();

        if ($patterns !== []) {
            $clauses = [];

            foreach ($patterns as $i => $pattern) {
                $clauses[] = 't.`title` LIKE :pattern' . $i;
                $bindings['pattern' . $i] = '%' . addcslashes($pattern, '\\%_') . '%';
            }

            $where[] = '(' . implode(' OR ', $clauses) . ')';
        }

        // Le drapeau adulte vit sur la catégorie, pas sur le torrent : c'est
        // une déclaration unique plutôt qu'un jugement release par release.
        if ($query->hideAdult) {
            $where[] = 'c.`is_adult` = 0';
        }

        if ($query->categorySlugs !== []) {
            $slugs = [];

            foreach (array_values($query->categorySlugs) as $i => $slug) {
                $slugs[] = ':slug' . $i;
                $bindings['slug' . $i] = $slug;
            }

            $where[] = 'c.`slug` IN (' . implode(', ', $slugs) . ')';
        }

        return [implode(' AND ', $where), $bindings];
    }
}
