<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Messages de forum.
 *
 * `content_rendered` porte le HTML produit par le rendu Markdown : il est
 * généré et échappé côté serveur à l'écriture, ce qui évite de re-rendre (et
 * de ré-échapper) à chaque lecture. `is_first` marque le premier message d'un
 * sujet, qui en est aussi le titre rédigé.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des messages de forum';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `forum_posts` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `topic_id` INT UNSIGNED NOT NULL,
                `author_id` INT UNSIGNED NOT NULL,
                `content` TEXT NOT NULL,
                `content_rendered` MEDIUMTEXT NOT NULL,
                `is_first` TINYINT(1) NOT NULL DEFAULT 0,
                `is_edited` TINYINT(1) NOT NULL DEFAULT 0,
                `edited_at` DATETIME NULL,
                `edited_by_id` INT UNSIGNED NULL,
                `like_count` INT UNSIGNED NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_forum_posts_topic` (`topic_id`, `created_at`),
                KEY `idx_forum_posts_author` (`author_id`),
                CONSTRAINT `fk_forum_posts_topic`
                    FOREIGN KEY (`topic_id`) REFERENCES `forum_topics` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_forum_posts_author`
                    FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `forum_posts`');
    }
};
