<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

/**
 * Alertes d'essaim : marquage et éligibilité.
 *
 * Consommé par `TorrentRepository`, qui fournit les clauses partagées
 * (`searchClause()`, `listSelect()`, `listQuery()`…) et la connexion.
 */
trait TorrentSwarm
{
    /**
     * Note qu'une alerte d'essaim vient d'être envoyée pour ce torrent.
     */
    public function markSwarmAlerted(int $id): void
    {
        $this->connection->execute(
            'UPDATE `torrents` SET `swarm_alerted_at` = NOW() WHERE `id` = :id',
            ['id' => $id],
        );
    }
    /**
     * Efface la trace d'alerte : l'essaim est reparti, la prochaine chute
     * devra pouvoir être signalée à nouveau.
     */
    public function clearSwarmAlert(int $id): void
    {
        $this->connection->execute(
            'UPDATE `torrents` SET `swarm_alerted_at` = NULL WHERE `id` = :id',
            ['id' => $id],
        );
    }
    /**
     * Le torrent peut-il faire l'objet d'une nouvelle alerte ?
     *
     * @param array<string, mixed> $torrent
     */
    public static function alertable(array $torrent, int $cooldownDays): bool
    {
        $dernier = $torrent['swarm_alerted_at'] ?? null;

        if ($dernier === null) {
            return true;
        }

        return strtotime((string) $dernier) < time() - max(1, $cooldownDays) * 86400;
    }
}
