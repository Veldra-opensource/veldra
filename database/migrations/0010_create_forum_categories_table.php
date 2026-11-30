<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Catégories du forum.
 *
 * Les catégories sont créées par le seeder : ce schéma ne porte que la
 * structure. `position` ordonne l'affichage ; `is_active` permet de fermer une
 * catégorie sans la supprimer.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Catégories du forum';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `forum_categories` (
                `id` SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(60) NOT NULL,
                `slug` VARCHAR(80) NOT NULL,
                `description` VARCHAR(255) NULL,
                `position` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_forum_categories_slug` (`slug`),
                KEY `idx_forum_categories_position` (`position`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `forum_categories`');
    }
};
