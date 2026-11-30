<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Badges et leur attribution.
 *
 * FEATURES.md les annonce depuis le début (« Seed Master », « Helpful »,
 * « Veteran »…) sans qu'aucune table n'existe.
 *
 * Le critère est décrit en base (`rule` + `threshold`) plutôt qu'en dur dans le
 * code : ajouter un palier ou en créer un nouveau se fait depuis
 * l'administration, sans déploiement.
 *
 * `awarded_at` conserve la date d'obtention : un badge se gagne, il ne se
 * recalcule pas à chaque affichage.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Badges et attributions';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `badges` (
                `id` SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `slug` VARCHAR(50) NOT NULL,
                `name` VARCHAR(80) NOT NULL,
                `description` VARCHAR(255) NOT NULL,
                `icon` VARCHAR(30) NOT NULL DEFAULT "trophy",
                `color` CHAR(7) NOT NULL DEFAULT "#4f7cff",

                -- Critère automatique : reputation, forum_posts, seniority_days,
                -- seedtime_hours. NULL pour un badge remis à la main.
                `rule` VARCHAR(30) NULL,
                `threshold` INT UNSIGNED NOT NULL DEFAULT 0,

                `position` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_badges_slug` (`slug`),
                KEY `idx_badges_rule` (`rule`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `badges`');
    }
};
