<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Demandes de contenu : un membre réclame un titre absent du catalogue,
 * le staff (ou l'uploader) le remplit et lie le torrent publié.
 *
 * Une demande ouverte attend son contenu ; une demande remplie pointe vers le
 * torrent qui l'a satisfaite. La suppression d'un membre efface ses demandes,
 * la suppression d'un torrent ou d'une catégorie libère simplement la colonne
 * correspondante sans perdre la demande.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des demandes de contenu';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `content_requests` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `title` VARCHAR(255) NOT NULL,
                `description` TEXT DEFAULT NULL,
                `category_id` INT UNSIGNED DEFAULT NULL,
                `status` VARCHAR(16) NOT NULL DEFAULT \'open\',
                `torrent_id` INT UNSIGNED DEFAULT NULL,
                `filled_at` DATETIME DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `content_requests_user_idx` (`user_id`),
                KEY `content_requests_status_idx` (`status`),
                CONSTRAINT `fk_content_requests_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_content_requests_category`
                    FOREIGN KEY (`category_id`) REFERENCES `torrent_categories` (`id`) ON DELETE SET NULL,
                CONSTRAINT `fk_content_requests_torrent`
                    FOREIGN KEY (`torrent_id`) REFERENCES `torrents` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `content_requests`');
    }
};
