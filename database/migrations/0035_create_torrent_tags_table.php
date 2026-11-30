<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Tags de torrents (libellés de contenu, ex. « 4K », « VOSTFR », « FLAC »).
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Tags des torrents';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `torrent_tags` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(60) NOT NULL,
                `slug` VARCHAR(60) NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_torrent_tags_slug` (`slug`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'CREATE TABLE `torrent_tag_torrent` (
                `torrent_id` INT UNSIGNED NOT NULL,
                `tag_id` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`torrent_id`, `tag_id`),
                KEY `idx_torrent_tag_torrent_tag` (`tag_id`),
                CONSTRAINT `fk_torrent_tag_torrent`
                    FOREIGN KEY (`torrent_id`) REFERENCES `torrents` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_torrent_tag_tag`
                    FOREIGN KEY (`tag_id`) REFERENCES `torrent_tags` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `torrent_tag_torrent`');
        $connection->execute('DROP TABLE IF EXISTS `torrent_tags`');
    }
};
