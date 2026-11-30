<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Sessions actives.
 *
 * Le pilote par défaut reste le stockage fichier ; cette table existe pour deux
 * besoins fonctionnels que le fichier ne couvre pas :
 *   - déconnecter immédiatement toutes les sessions d\'un compte quand une
 *     restriction est appliquée (ANTI_ABUSE.md) ;
 *   - permettre à un utilisateur de fermer ses autres sessions.
 *
 * Elle ne stocke ni IP, ni user-agent, ni page consultée : ce serait un journal
 * de navigation, interdit par la politique Zero Log.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des sessions actives';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `sessions` (
                `id` CHAR(64) NOT NULL,
                `user_id` INT UNSIGNED NULL,
                `payload` MEDIUMTEXT NOT NULL,
                `last_activity` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_sessions_user` (`user_id`),
                KEY `idx_sessions_activity` (`last_activity`),
                CONSTRAINT `fk_sessions_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `sessions`');
    }
};
