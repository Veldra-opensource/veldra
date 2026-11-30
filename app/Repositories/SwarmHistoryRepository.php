<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Connection;

/**
 * Mémoire des essaims, jour par jour.
 *
 * Trois nombres par torrent et par jour. Rien d'identifiant n'y entre : c'est
 * une mesure de population, pas un journal d'activité.
 */
final class SwarmHistoryRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Enregistre le relevé du jour pour un torrent.
     *
     * Un second passage le même jour corrige la ligne au lieu d'en ajouter
     * une : la courbe doit rester à un point par jour, quelle que soit la
     * fréquence à laquelle la tâche tourne.
     */
    public function record(int $torrentId, int $seeders, int $leechers, int $publicSeeders): void
    {
        $this->connection->execute(
            'INSERT INTO `torrent_swarm_history`
                (`torrent_id`, `day`, `seeders`, `leechers`, `public_seeders`)
             VALUES (:id, CURDATE(), :s, :l, :p)
             ON DUPLICATE KEY UPDATE
                `seeders` = VALUES(`seeders`),
                `leechers` = VALUES(`leechers`),
                `public_seeders` = VALUES(`public_seeders`),
                `recorded_at` = CURRENT_TIMESTAMP',
            ['id' => $torrentId, 's' => $seeders, 'l' => $leechers, 'p' => $publicSeeders],
        );
    }

    /**
     * Courbe d'un torrent sur les N derniers jours, trous compris.
     *
     * Les jours sans relevé n'existent pas en base ; les restituer permet à
     * l'affichage de montrer une interruption au lieu de rapprocher deux
     * points distants et de suggérer une continuité qui n'a pas eu lieu.
     *
     * @return list<array{day: string, seeders: int, leechers: int, public_seeders: int, releve: bool}>
     */
    public function forTorrent(int $torrentId, int $days): array
    {
        $days = max(1, $days);

        $rows = $this->connection->select(
            'SELECT `day`, `seeders`, `leechers`, `public_seeders`
             FROM `torrent_swarm_history`
             WHERE `torrent_id` = :id AND `day` >= DATE_SUB(CURDATE(), INTERVAL :jours DAY)
             ORDER BY `day`',
            ['id' => $torrentId, 'jours' => $days - 1],
        );

        $connus = [];

        foreach ($rows as $row) {
            $connus[(string) $row['day']] = $row;
        }

        $serie = [];
        $depart = time() - ($days - 1) * 86400;

        for ($i = 0; $i < $days; ++$i) {
            $jour = date('Y-m-d', $depart + $i * 86400);
            $releve = $connus[$jour] ?? null;

            $serie[] = [
                'day' => $jour,
                'seeders' => (int) ($releve['seeders'] ?? 0),
                'leechers' => (int) ($releve['leechers'] ?? 0),
                'public_seeders' => (int) ($releve['public_seeders'] ?? 0),
                'releve' => $releve !== null,
            ];
        }

        return $serie;
    }

    /**
     * Torrents dont l'essaim s'effondre.
     *
     * Compare le relevé du jour au meilleur des N derniers jours. C'est ce que
     * la photographie instantanée ne peut pas voir : un torrent qui passe de
     * douze seedeurs à trois se porte encore « bien » dans l'absolu, et très
     * mal dans les faits.
     *
     * @return list<array{torrent_id: int, title: string, actuel: int, sommet: int}>
     */
    public function declining(int $days, int $dropPercent): array
    {
        // Les agrégats sont calculés dans une sous-requête, puis filtrés à
        // l'extérieur : MariaDB refuse qu'un alias d'agrégat serve d'opérande
        // dans une expression du HAVING (« reference to group function »).
        return $this->connection->select(
            'SELECT `torrent_id`, `title`, `actuel`, `sommet`
             FROM (
                 SELECT h.`torrent_id`,
                        t.`title`,
                        MAX(CASE WHEN h.`day` = CURDATE() THEN h.`seeders` + h.`public_seeders` END) AS `actuel`,
                        MAX(h.`seeders` + h.`public_seeders`) AS `sommet`
                 FROM `torrent_swarm_history` h
                 JOIN `torrents` t ON t.`id` = h.`torrent_id` AND t.`status` = \'active\'
                 WHERE h.`day` >= DATE_SUB(CURDATE(), INTERVAL :jours DAY)
                 GROUP BY h.`torrent_id`, t.`title`
             ) AS mesures
             WHERE `sommet` > 0
               AND `actuel` IS NOT NULL
               AND `actuel` <= `sommet` * (100 - :chute) / 100
             ORDER BY (`sommet` - `actuel`) DESC',
            ['jours' => max(1, $days), 'chute' => max(1, min(99, $dropPercent))],
        );
    }

    /**
     * Purge les relevés au-delà de la rétention.
     */
    public function purge(int $days): int
    {
        return $this->connection->execute(
            'DELETE FROM `torrent_swarm_history` WHERE `day` < DATE_SUB(CURDATE(), INTERVAL :jours DAY)',
            ['jours' => max(1, $days)],
        );
    }
}
