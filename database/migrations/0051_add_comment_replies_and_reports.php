<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Réponses et signalements des commentaires de torrents.
 *
 * Une réponse porte `parent_id` vers un commentaire racine : l'imbrication est
 * volontairement limitée à un niveau (FEATURES.md), une réponse à une réponse
 * n'a pas de sens ici. La clé d'unicité existante sur les signalements
 * (signaleur, type, objet) s'applique telle quelle au nouveau type : signaler
 * un commentaire plusieurs fois ne crée pas de doublon dans la file.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Réponses et signalements des commentaires';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrent_comments`
             ADD COLUMN `parent_id` INT UNSIGNED NULL DEFAULT NULL AFTER `torrent_id`,
             ADD KEY `idx_torrent_comments_parent` (`parent_id`),
             ADD CONSTRAINT `fk_torrent_comments_parent`
                 FOREIGN KEY (`parent_id`) REFERENCES `torrent_comments` (`id`) ON DELETE CASCADE'
        );

        $connection->execute(
            'ALTER TABLE `reports`
             MODIFY COLUMN `subject_type`
                 ENUM("forum_post", "forum_topic", "message", "user", "torrent_comment") NOT NULL'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `reports`
             MODIFY COLUMN `subject_type`
                 ENUM("forum_post", "forum_topic", "message", "user") NOT NULL'
        );

        $connection->execute(
            'ALTER TABLE `torrent_comments`
             DROP FOREIGN KEY `fk_torrent_comments_parent`,
             DROP KEY `idx_torrent_comments_parent`,
             DROP COLUMN `parent_id`'
        );
    }
};
