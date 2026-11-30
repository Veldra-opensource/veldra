<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Models\User;
use AtlasTorrent\Core\Database\Repository;

/**
 * Agrégats du site pour le tableau de bord de l'administration.
 *
 * Uniquement des comptages et des sommes : aucune requête ne renvoie qui a
 * fait quoi ni quand (Zero Log, SECURITY.md).
 */
final class SiteStatisticsRepository extends Repository
{
    /**
     * Nombre total de lignes d'une table. Le nom vient toujours du code.
     */
    public function countRows(string $table): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `' . $table . '`'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function memberCounts(): ?array
    {
        return $this->connection->selectOne(
            'SELECT
                COUNT(*) AS `total`,
                SUM(`deleted_at` IS NULL) AS `actifs`,
                SUM(`restriction_level` > 0) AS `restreints`,
                SUM(`created_at` > (NOW() - INTERVAL 30 DAY)) AS `recents`
             FROM `users`'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function catalogueCounts(): ?array
    {
        return $this->connection->selectOne(
            'SELECT
                SUM(`status` = \'active\') AS `en_ligne`,
                SUM(`status` = \'pending\') AS `en_attente`,
                SUM(`status` = \'removed\') AS `retires`,
                SUM(`is_exclusive` = 1 AND `status` = \'active\') AS `exclusivites`,
                SUM(`is_freeleech` = 1 AND `status` = \'active\') AS `freeleech`,
                SUM(`status` = \'active\' AND `seeders` > 0) AS `avec_seeders`,
                COALESCE(SUM(CASE WHEN `status` = \'active\' THEN `size_bytes` ELSE 0 END), 0) AS `volume`
             FROM `torrents`'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function averageRatio(): ?array
    {
        return $this->connection->selectOne(
            'SELECT ROUND(AVG((CAST(`uploaded` + `credited_upload` AS SIGNED) - CAST(`downloaded` AS SIGNED)) / :unit), 2) AS `ratio_moyen`
             FROM `users`
             WHERE `deleted_at` IS NULL AND `downloaded` > 0',
            ['unit' => User::RATIO_UNIT_BYTES],
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function byCategory(): array
    {
        return $this->connection->select(
            'SELECT c.`name`, COUNT(t.`id`) AS `total`,
                    COALESCE(SUM(t.`size_bytes`), 0) AS `volume`
             FROM `torrent_categories` c
             LEFT JOIN `torrents` t ON t.`category_id` = c.`id` AND t.`status` = \'active\'
             GROUP BY c.`id`, c.`name`, c.`position`
             ORDER BY `total` DESC, c.`position`'
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function torrentsByMonth(): array
    {
        return $this->connection->select(
            'SELECT DATE_FORMAT(`created_at`, \'%Y-%m\') AS `mois`, COUNT(*) AS `total`
             FROM `torrents`
             WHERE `created_at` > (NOW() - INTERVAL 12 MONTH)
             GROUP BY `mois`
             ORDER BY `mois`'
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function signupsByMonth(): array
    {
        return $this->connection->select(
            'SELECT DATE_FORMAT(`created_at`, \'%Y-%m\') AS `mois`, COUNT(*) AS `total`
             FROM `users`
             WHERE `created_at` > (NOW() - INTERVAL 12 MONTH)
             GROUP BY `mois`
             ORDER BY `mois`'
        );
    }
}
