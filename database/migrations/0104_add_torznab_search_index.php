<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Index composite pour la synchronisation RSS de Radarr et Sonarr.
 *
 * Leur appel le plus fréquent — toutes les quinze minutes, par client — est
 * « les N derniers torrents actifs » :
 *
 *     WHERE status = 'active' ORDER BY created_at DESC LIMIT n
 *
 * L'index `idx_torrents_status` seul ne couvre que le filtre : MySQL doit
 * ensuite trier tous les torrents actifs pour n'en garder que quelques-uns.
 * L'index composite donne le filtre *et* l'ordre, et la requête se réduit à
 * lire les premières entrées.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Index (status, created_at) pour la recherche Torznab';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
             ADD INDEX `idx_torrents_status_created` (`status`, `created_at` DESC, `id` DESC)'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents` DROP INDEX `idx_torrents_status_created`'
        );
    }
};
