<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Teams et rattachement des torrents.
 *
 * Une team est créée par le staff (permission team.manage) et rejoint par ses
 * membres. Un torrent peut être rattaché à la team de son uploader : le
 * rattachement est optionnel, et la suppression d'une team ne supprime pas
 * les torrents (ON DELETE SET NULL) — le contenu survit à la team.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Teams et rattachement des torrents';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `teams` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(64) NOT NULL,
                `slug` VARCHAR(64) NOT NULL,
                `description` TEXT NULL,
                `color` CHAR(7) NULL,
                `created_by` INT UNSIGNED NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_teams_slug` (`slug`),
                KEY `idx_teams_created_by` (`created_by`),
                CONSTRAINT `fk_teams_created_by`
                    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'CREATE TABLE `team_members` (
                `team_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `role` ENUM(\'leader\', \'member\') NOT NULL DEFAULT \'member\',
                `joined_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`team_id`, `user_id`),
                KEY `idx_team_members_user` (`user_id`),
                CONSTRAINT `fk_team_members_team`
                    FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_team_members_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'ALTER TABLE `torrents`
             ADD COLUMN `team_id` INT UNSIGNED NULL DEFAULT NULL AFTER `uploader_id`,
             ADD KEY `idx_torrents_team` (`team_id`),
             ADD CONSTRAINT `fk_torrents_team`
                 FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`)
                 ON DELETE SET NULL ON UPDATE CASCADE'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
             DROP FOREIGN KEY `fk_torrents_team`,
             DROP KEY `idx_torrents_team`,
             DROP COLUMN `team_id`'
        );

        $connection->execute('DROP TABLE IF EXISTS `team_members`');
        $connection->execute('DROP TABLE IF EXISTS `teams`');
    }
};
