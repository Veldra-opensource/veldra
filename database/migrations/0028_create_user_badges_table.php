<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Badges obtenus par les membres.
 *
 * Une seule ligne par couple membre × badge : l'unicité rend l'attribution
 * idempotente, ce qui permet de rejouer l'évaluation des critères aussi souvent
 * qu'on veut sans risque de doublon.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Badges obtenus par les membres';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `user_badges` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `badge_id` SMALLINT UNSIGNED NOT NULL,
                `awarded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_user_badge` (`user_id`, `badge_id`),
                KEY `idx_user_badges_badge` (`badge_id`),
                CONSTRAINT `fk_user_badges_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_user_badges_badge`
                    FOREIGN KEY (`badge_id`) REFERENCES `badges` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `user_badges`');
    }
};
