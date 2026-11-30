<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Forums (sous-forums) du forum.
 *
 * Une catégorie regroupe plusieurs forums. Les compteurs et le « dernier
 * message » sont dénormalisés : la page d'accueil du forum les lit d'une seule
 * requête au lieu d'un sous-ensemble par ligne. Ces colonnes sont tenues à jour
 * dans la transaction d'écriture (ForumService), jamais par déclencheur.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des forums du forum';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `forum_forums` (
                `id` SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `category_id` SMALLINT UNSIGNED NOT NULL,
                `name` VARCHAR(80) NOT NULL,
                `slug` VARCHAR(100) NOT NULL,
                `description` VARCHAR(255) NULL,
                `position` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `topic_count` INT UNSIGNED NOT NULL DEFAULT 0,
                `post_count` INT UNSIGNED NOT NULL DEFAULT 0,
                `last_topic_id` INT UNSIGNED NULL,
                `last_topic_title` VARCHAR(120) NULL,
                `last_post_at` DATETIME NULL,
                `last_poster_id` INT UNSIGNED NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_forum_forums_slug` (`slug`),
                KEY `idx_forum_forums_category_position` (`category_id`, `position`),
                CONSTRAINT `fk_forum_forums_category`
                    FOREIGN KEY (`category_id`) REFERENCES `forum_categories` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `forum_forums`');
    }
};
