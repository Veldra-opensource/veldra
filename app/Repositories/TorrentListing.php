<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

/**
 * Listes paginées : catalogue, favoris, teams, et leurs décomptes.
 *
 * Consommé par `TorrentRepository`, qui fournit les clauses partagées
 * (`searchClause()`, `listSelect()`, `listQuery()`…) et la connexion.
 */
trait TorrentListing
{
    /**
     * Liste paginée du catalogue, filtrée par catégorie et/ou terme.
     *
     * @param list<int> $favoriteIds Identifiants favoris de l'utilisateur.
     * @return array<int, array<string, mixed>>
     */
    public function paginate(
        int $limit,
        int $offset,
        string $search = '',
        ?int $categoryId = null,
        bool $freeleechOnly = false,
        string $sort = 'recent',
        array $favoriteIds = [],
        int $userId = 0,
        bool $exclusiveOnly = false,
        array $attributeGroups = [],
        bool $hideAdult = false,
        array $filters = [],
    ): array {
        $where = ["t.`status` = 'active'"];
        $bindings = [];
        $orderExtra = '';
        $orderExtraBindings = [];

        if ($search !== '') {
            [
                'where' => $searchWhere,
                'bindings' => $searchBindings,
                'order' => $searchOrder,
                'orderBindings' => $searchOrderBindings,
            ] = $this->searchClause($search, 't.');
            $where[] = $searchWhere;
            $bindings += $searchBindings;
            $orderExtra = $searchOrder;
            $orderExtraBindings = $searchOrderBindings;
        }

        if ($categoryId !== null) {
            $where[] = 't.`category_id` IN (
                WITH RECURSIVE `cat_tree` (`id`) AS (
                    SELECT `id` FROM `torrent_categories` WHERE `id` = :category_id
                    UNION ALL
                    SELECT `c`.`id` FROM `torrent_categories` `c`
                    JOIN `cat_tree` ON `c`.`parent_id` = `cat_tree`.`id`
                )
                SELECT `id` FROM `cat_tree`
            )';
            $bindings['category_id'] = $categoryId;
        }

        if ($freeleechOnly) {
            $where[] = 't.`is_freeleech` = 1';
        }

        if ($exclusiveOnly) {
            $where[] = 't.`is_exclusive` = 1';
        }

        $where = [...$where, ...$this->attributeClauses($attributeGroups)];

        if ($hideAdult) {
            $where = [...$where, ...$this->adultClause(true)];
        }

        [$advancedWhere, $advancedBindings] = $this->advancedClauses($filters, 't');
        $where = [...$where, ...$advancedWhere];
        $bindings += $advancedBindings;

        $orderBy = match ($sort) {
            // Les tris par seeders et leechers suivent les compteurs affichés, publics compris.
            'seeders' => '(t.`seeders` + t.`public_seeders`) DESC, t.`created_at` DESC',
            'leechers' => '(t.`leechers` + t.`public_leechers`) DESC, t.`created_at` DESC',
            'size' => 't.`size_bytes` DESC, t.`created_at` DESC',
            'name' => 't.`title` COLLATE utf8mb4_unicode_ci ASC',
            default => 'COALESCE(t.`published_at`, t.`created_at`) DESC, t.`id` DESC',
        };

        if ($orderExtra !== '') {
            // En recherche, la pertinence prime sur le tri choisi : retrouver le
            // bon torrent est le premier besoin, le tri départage les égalités.
            $orderBy = $orderExtra . ', ' . $orderBy;
        }

        [$favoriteClause, $favoriteBindings] = $this->favoriteClause($favoriteIds, $userId);

        return $this->connection->select(
            $this->listSelect($favoriteClause)
            . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY ' . $orderBy
            . ' LIMIT ' . $limit . ' OFFSET ' . max(0, $offset),
            $bindings + $orderExtraBindings + $favoriteBindings,
        );
    }
    public function countList(
        string $search = '',
        ?int $categoryId = null,
        bool $freeleechOnly = false,
        bool $exclusiveOnly = false,
        array $attributeGroups = [],
        bool $hideAdult = false,
        array $filters = [],
    ): int {
        $where = ["`status` = 'active'"];
        $bindings = [];

        if ($search !== '') {
            [
                'where' => $searchWhere,
                'bindings' => $searchBindings,
            ] = $this->searchClause($search);
            $where[] = $searchWhere;
            $bindings += $searchBindings;
        }

        if ($categoryId !== null) {
            $where[] = '`category_id` IN (
                WITH RECURSIVE `cat_tree` (`id`) AS (
                    SELECT `id` FROM `torrent_categories` WHERE `id` = :category_id
                    UNION ALL
                    SELECT `c`.`id` FROM `torrent_categories` `c`
                    JOIN `cat_tree` ON `c`.`parent_id` = `cat_tree`.`id`
                )
                SELECT `id` FROM `cat_tree`
            )';
            $bindings['category_id'] = $categoryId;
        }

        if ($freeleechOnly) {
            $where[] = '`is_freeleech` = 1';
        }

        if ($exclusiveOnly) {
            $where[] = '`is_exclusive` = 1';
        }

        $where = [...$where, ...$this->attributeClauses($attributeGroups, '`torrents`')];

        if ($hideAdult) {
            $where = [...$where, ...$this->adultClause(true, '`torrents`')];
        }

        [$advancedWhere, $advancedBindings] = $this->advancedClauses($filters, '`torrents`');
        $where = [...$where, ...$advancedWhere];
        $bindings += $advancedBindings;

        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `torrents` WHERE ' . implode(' AND ', $where),
            $bindings,
        );
    }
    /**
     * Torrents favoris d'un membre, du plus récent favori au plus ancien.
     *
     * @return array<int, array<string, mixed>>
     */
    public function paginateFavorites(int $userId, int $limit, int $offset, bool $hideAdult = false): array
    {
        $where = "f.`user_id` = :user_id AND t.`status` = 'active'";

        if ($hideAdult) {
            $where .= ' AND ' . implode(' ', $this->adultClause(true));
        }

        return $this->connection->select(
            $this->listSelect('1')
            . ' JOIN `torrent_favorites` f ON f.`torrent_id` = t.`id`
             WHERE ' . $where . '
             ORDER BY f.`created_at` DESC, t.`id` DESC
             LIMIT ' . $limit . ' OFFSET ' . max(0, $offset),
            ['user_id' => $userId],
        );
    }
    public function countFavorites(int $userId, bool $hideAdult = false): int
    {
        $where = "f.`user_id` = :user_id AND t.`status` = 'active'";

        if ($hideAdult) {
            $where .= ' AND ' . implode(' ', $this->adultClause(true));
        }

        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `torrent_favorites` f
             JOIN `torrents` t ON t.`id` = f.`torrent_id`
             WHERE ' . $where,
            ['user_id' => $userId],
        );
    }
    /**
     * Torrents rattachés à une team.
     *
     * @param list<int> $favoriteIds
     * @return array<int, array<string, mixed>>
     */
    public function paginateByTeam(
        int $teamId,
        int $limit,
        int $offset,
        array $favoriteIds = [],
        int $userId = 0,
        bool $hideAdult = false,
    ): array {
        [$favoriteClause, $favoriteBindings] = $this->favoriteClause($favoriteIds, $userId);

        $where = "t.`team_id` = :team_id AND t.`status` = 'active'";

        if ($hideAdult) {
            $where .= ' AND ' . implode(' ', $this->adultClause(true));
        }

        return $this->connection->select(
            $this->listSelect($favoriteClause)
            . ' WHERE ' . $where
             . ' ORDER BY COALESCE(t.`published_at`, t.`created_at`) DESC, t.`id` DESC
             LIMIT ' . $limit . ' OFFSET ' . max(0, $offset),
            ['team_id' => $teamId] + $favoriteBindings,
        );
    }
    public function countByTeam(int $teamId, bool $hideAdult = false): int
    {
        $where = "`team_id` = :team_id AND `status` = 'active'";

        if ($hideAdult) {
            $where .= ' AND ' . implode(' ', $this->adultClause(true, '`torrents`'));
        }

        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `torrents` WHERE ' . $where,
            ['team_id' => $teamId],
        );
    }
}
