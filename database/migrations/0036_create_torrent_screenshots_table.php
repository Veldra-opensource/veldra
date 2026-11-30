<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Captures d'écran d'un torrent.
 *
 * Le nom disque est aléatoire (32 hex + .webp), comme pour les images du
 * forum : il ne reflète jamais le contenu et n'autorise aucune traversée de
 * chemin (SECURITY.md). La première image sert de miniature de survol.
 *
 * `filename` suit la convention du forum (VARCHAR(64)).
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Captures d\'écran des torrents';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `torrent_screenshots` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `torrent_id` INT UNSIGNED NOT NULL,
                `filename` VARCHAR(64) NOT NULL,
                `width` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `height` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `position` INT UNSIGNED NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_torrent_screenshots_filename` (`filename`),
                KEY `idx_torrent_screenshots_torrent` (`torrent_id`, `position`),
                CONSTRAINT `fk_torrent_screenshots_torrent`
                    FOREIGN KEY (`torrent_id`) REFERENCES `torrents` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `torrent_screenshots`');
    }
};
