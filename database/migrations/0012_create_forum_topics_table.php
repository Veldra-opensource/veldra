<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Sujets de forum.
 *
 * La pagination et la liste des sujets s'appuient sur les colonnes
 * dénormalisées (`post_count`, `last_post_at`, `last_poster_id`) : les mises à
 * jour se font dans la transaction d'écriture. `views` est un compteur agrégé,
 * conforme à la politique Zero Log (SECURITY.md) — il mesure un volume, jamais
 * un parcours individuel.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des sujets de forum';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `forum_topics` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `forum_id` SMALLINT UNSIGNED NOT NULL,
                `author_id` INT UNSIGNED NOT NULL,
                `title` VARCHAR(120) NOT NULL,
                `is_pinned` TINYINT(1) NOT NULL DEFAULT 0,
                `is_locked` TINYINT(1) NOT NULL DEFAULT 0,
                `views` INT UNSIGNED NOT NULL DEFAULT 0,
                `post_count` INT UNSIGNED NOT NULL DEFAULT 1,
                `last_post_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `last_poster_id` INT UNSIGNED NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_forum_topics_forum` (`forum_id`, `is_pinned`, `last_post_at`),
                KEY `idx_forum_topics_author` (`author_id`),
                KEY `idx_forum_topics_last_post` (`last_post_at`),
                CONSTRAINT `fk_forum_topics_forum`
                    FOREIGN KEY (`forum_id`) REFERENCES `forum_forums` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_forum_topics_author`
                    FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `forum_topics`');
    }
};
