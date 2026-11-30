<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Favoris de torrents.
 *
 * Un torrent est favori ou non pour un membre : la paire est la clé, aucune
 * ligne en double possible.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Favoris de torrents';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `torrent_favorites` (
                `user_id` INT UNSIGNED NOT NULL,
                `torrent_id` INT UNSIGNED NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`user_id`, `torrent_id`),
                KEY `idx_torrent_favorites_torrent` (`torrent_id`),
                CONSTRAINT `fk_torrent_favorites_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_torrent_favorites_torrent`
                    FOREIGN KEY (`torrent_id`) REFERENCES `torrents` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `torrent_favorites`');
    }
};
