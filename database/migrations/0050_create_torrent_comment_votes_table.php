<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Votes « Utile » sur les commentaires des torrents.
 *
 * Un membre ne vote qu'une fois par commentaire : la clé d'unicité le
 * garantit. Le compteur `vote_count` du commentaire est ajusté dans la même
 * transaction que l'insertion / la suppression (TorrentActionService), pour
 * que l'affichage d'une page de commentaires reste une lecture simple.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Votes des commentaires de torrents';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `torrent_comment_votes` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `comment_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_torrent_comment_vote` (`comment_id`, `user_id`),
                KEY `idx_torrent_comment_votes_user` (`user_id`),
                CONSTRAINT `fk_torrent_comment_votes_comment`
                    FOREIGN KEY (`comment_id`) REFERENCES `torrent_comments` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_torrent_comment_votes_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'ALTER TABLE `torrent_comments`
             ADD COLUMN `vote_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `content_rendered`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrent_comments` DROP COLUMN `vote_count`'
        );

        $connection->execute('DROP TABLE IF EXISTS `torrent_comment_votes`');
    }
};
