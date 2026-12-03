<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Demandes de création de team et demandes d'adhésion.
 *
 * Tout membre peut demander une team ; le staff tranche sur pièces (liens
 * et explication du demandeur), pour qu'on ne puisse pas s'approprier le nom
 * d'une team qui existe ailleurs. Le demandeur accepté devient responsable.
 *
 * L'adhésion à une team passe désormais par son responsable : rejoindre
 * librement une team permettait de publier sous son nom sans en faire partie.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Demandes de création de team et d\'adhésion';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `team_requests` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `name` VARCHAR(64) NOT NULL,
                `slug` VARCHAR(64) NOT NULL,
                `description` TEXT NULL,
                `color` CHAR(7) NULL,
                `proof` TEXT NOT NULL,
                `status` ENUM(\'pending\', \'accepted\', \'refused\') NOT NULL DEFAULT \'pending\',
                `refusal_reason` VARCHAR(500) NULL,
                `reviewed_by` INT UNSIGNED NULL,
                `reviewed_at` DATETIME NULL,
                `team_id` INT UNSIGNED NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_team_requests_status` (`status`, `created_at`),
                KEY `idx_team_requests_user` (`user_id`),
                KEY `idx_team_requests_slug` (`slug`),
                CONSTRAINT `fk_team_requests_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_team_requests_reviewer`
                    FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
                CONSTRAINT `fk_team_requests_team`
                    FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `team_join_requests` (
                `team_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`team_id`, `user_id`),
                KEY `idx_team_join_requests_user` (`user_id`),
                CONSTRAINT `fk_team_join_requests_team`
                    FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_team_join_requests_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `team_join_requests`');
        $connection->execute('DROP TABLE IF EXISTS `team_requests`');
    }
};
