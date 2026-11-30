<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Obligations Hit & Run.
 *
 * Un Hit & Run est créé à chaque téléchargement d'un torrent privé : le membre
 * doit seed un certain temps (`seedtime_required_seconds`) avant une échéance
 * (`deadline_at`). Le temps de seed réel est mesuré par le tracker (base
 * `atlas_tracker`) et relu via l'API interne : la politique vit côté web, la
 * télémétrie côté tracker, sans accès croisé aux bases (SECURITY.md).
 *
 * Un seul enregistrement par couple (user, torrent) : les re-téléchargements
 * n'empilent pas d'obligations (UNIQUE). Le statut évolue :
 *   pending → cleared (seed suffisant avant l'échéance)
 *          → expired (échéance passée sans seed suffisant)
 *          → waived  (levée par un modérateur, ANTI_ABUSE.md)
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Obligations Hit & Run des téléchargements privés';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `hit_and_runs` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,

                -- Obligé.
                `user_id` INT UNSIGNED NOT NULL,

                -- Torrent téléchargé.
                `torrent_id` INT UNSIGNED NOT NULL,

                -- Temps de seed exigé, en secondes (ex. 259200 = 72 h).
                `seedtime_required_seconds` INT UNSIGNED NOT NULL,

                -- Échéance : à partir de là, un seed insuffisant rend le H&R
                -- expiré et donc visible du staff et de l\'intéressé.
                `deadline_at` DATETIME NOT NULL,

                `status` ENUM(\'pending\', \'cleared\', \'expired\', \'waived\')
                    NOT NULL DEFAULT \'pending\',

                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `cleared_at` DATETIME NULL,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_hr_user_torrent` (`user_id`, `torrent_id`),
                KEY `idx_hr_status_deadline` (`status`, `deadline_at`),

                CONSTRAINT `fk_hr_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_hr_torrent`
                    FOREIGN KEY (`torrent_id`) REFERENCES `torrents` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `hit_and_runs`');
    }
};
