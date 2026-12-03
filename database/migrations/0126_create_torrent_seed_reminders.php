<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Relances des auteurs dont la publication en attente n'est pas en seed.
 *
 * Une ligne par publication relancée : le dernier palier atteint (1 h, 6 h,
 * 12 h…) et la date de la dernière notification réellement envoyée. Le palier
 * empêche de relancer deux fois pour le même seuil ; la date s'affiche dans la
 * file de modération.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Relances automatiques des publications en attente sans seed';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `torrent_seed_reminders` (
                `torrent_id` INT UNSIGNED NOT NULL,
                `level` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `reminded_at` DATETIME NULL,
                PRIMARY KEY (`torrent_id`),
                CONSTRAINT `fk_seed_reminders_torrent`
                    FOREIGN KEY (`torrent_id`) REFERENCES `torrents` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `torrent_seed_reminders`');
    }
};
