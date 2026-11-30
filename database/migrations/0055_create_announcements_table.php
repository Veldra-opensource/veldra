<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Annonces publiées par l'administration.
 *
 * Canal officiel (FEATURES.md) : chaque annonce est affichée en tête d'accueil
 * tant qu'elle est active. Le corps est rendu en Markdown à la publication et
 * stocké rendu, comme les descriptions de torrents.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Annonces de l\'administration';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `announcements` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `title` VARCHAR(120) NOT NULL,
                `content` TEXT NOT NULL,
                `content_rendered` TEXT NOT NULL,

                -- Auteur : membre de l\'administration.
                `author_id` INT UNSIGNED NOT NULL,

                -- Une annonce créée peut rester désactivée le temps d\'être
                -- relue ; seule la version active est diffusée.
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,

                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

                PRIMARY KEY (`id`),
                KEY `idx_announcements_active` (`is_active`, `created_at`),

                CONSTRAINT `fk_announcements_author`
                    FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `announcements`');
    }
};
