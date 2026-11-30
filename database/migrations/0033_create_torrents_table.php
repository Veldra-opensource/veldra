<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Torrents publiés sur le site.
 *
 * Chaque ligne représente une release unique : son hash identifie le contenu
 * auprès du tracker (TRACKER_ENGINE.md). Les statistiques seeders/leechers
 * sont une copie locale des valeurs du tracker, actualisée à l'affichage via
 * l'API interne lorsque celui-ci est joignable — jamais une source de vérité.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Torrents du catalogue';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `torrents` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `category_id` INT UNSIGNED NOT NULL,
                `uploader_id` INT UNSIGNED NOT NULL,
                `title` VARCHAR(255) NOT NULL,
                `info_hash` CHAR(40) NOT NULL,
                `description` TEXT NOT NULL,
                `description_rendered` TEXT NOT NULL,
                `size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `file_count` INT UNSIGNED NOT NULL DEFAULT 0,
                `seeders` INT UNSIGNED NOT NULL DEFAULT 0,
                `leechers` INT UNSIGNED NOT NULL DEFAULT 0,
                `times_completed` INT UNSIGNED NOT NULL DEFAULT 0,
                `is_freeleech` TINYINT(1) NOT NULL DEFAULT 0,
                `status` ENUM(\'pending\', \'active\', \'removed\') NOT NULL DEFAULT \'pending\',
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_torrents_info_hash` (`info_hash`),
                KEY `idx_torrents_category` (`category_id`, `created_at`),
                KEY `idx_torrents_status` (`status`),
                KEY `idx_torrents_uploader` (`uploader_id`),
                CONSTRAINT `fk_torrents_category`
                    FOREIGN KEY (`category_id`) REFERENCES `torrent_categories` (`id`) ON DELETE RESTRICT,
                CONSTRAINT `fk_torrents_uploader`
                    FOREIGN KEY (`uploader_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `torrents`');
    }
};
