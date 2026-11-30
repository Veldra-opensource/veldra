<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Pièces jointes du forum.
 *
 * Une pièce jointe est une image d'un message, recompressée en WebP par
 * ImageOptimizer au moment du dépôt. `post_id` est NULL tant que le message
 * n'est pas publié : les fichiers orphelins (upload avorté) sont purgés par
 * nettoyage périodique.
 *
 * Le nom disque est aléatoire et ne reflète jamais le nom d'origine : ni
 * exécution de contenu servi (WebP uniquement), ni fuite de nom utilisateur.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des pièces jointes du forum';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `forum_attachments` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `post_id` INT UNSIGNED NULL,
                `filename` VARCHAR(64) NOT NULL,
                `original_name` VARCHAR(190) NOT NULL,
                `mime` VARCHAR(64) NOT NULL,
                `size_bytes` INT UNSIGNED NOT NULL,
                `width` SMALLINT UNSIGNED NULL,
                `height` SMALLINT UNSIGNED NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_forum_attachments_filename` (`filename`),
                KEY `idx_forum_attachments_user` (`user_id`),
                KEY `idx_forum_attachments_post` (`post_id`),
                KEY `idx_forum_attachments_orphan` (`post_id`, `created_at`),
                CONSTRAINT `fk_forum_attachments_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_forum_attachments_post`
                    FOREIGN KEY (`post_id`) REFERENCES `forum_posts` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `forum_attachments`');
    }
};
