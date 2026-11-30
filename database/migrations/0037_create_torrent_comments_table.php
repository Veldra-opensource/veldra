<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Commentaires des torrents.
 *
 * Le contenu est stocké brut et rendu (Markdown via ForumRenderer), à
 * l'identique des messages de forum et de messagerie.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Commentaires des torrents';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `torrent_comments` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `torrent_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `content` TEXT NOT NULL,
                `content_rendered` TEXT NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_torrent_comments_torrent` (`torrent_id`, `created_at`),
                KEY `idx_torrent_comments_user` (`user_id`),
                CONSTRAINT `fk_torrent_comments_torrent`
                    FOREIGN KEY (`torrent_id`) REFERENCES `torrents` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_torrent_comments_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `torrent_comments`');
    }
};
