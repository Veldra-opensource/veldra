<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Retire la table `sessions`, qui n'a jamais servi.
 *
 * Les sessions sont des fichiers, servis par le gestionnaire natif de PHP dans
 * `storage/sessions`. Cette table existait en parallèle sans qu'aucune ligne
 * n'y soit jamais écrite — et deux endroits la visaient en croyant agir :
 * la révocation des sessions après réinitialisation d'un secret, et la tâche
 * de purge. Les deux ne faisaient rien, silencieusement.
 *
 * Ils ont été redirigés vers le stockage réel. La table n'a plus aucun
 * lecteur : la garder n'entretiendrait que la confusion pour qui débogue une
 * histoire de session.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Suppression de la table sessions, remplacée par le stockage fichier';
    }

    public function up(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `sessions`');
    }

    /**
     * Recrée la table dans sa forme d'origine.
     *
     * Elle repartira vide, et le restera : plus aucun code ne l'alimente.
     */
    public function down(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `sessions` (
                `id` CHAR(64) NOT NULL,
                `user_id` INT UNSIGNED NULL,
                `payload` MEDIUMTEXT NOT NULL,
                `last_activity` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_sessions_user` (`user_id`),
                KEY `idx_sessions_activity` (`last_activity`),
                CONSTRAINT `fk_sessions_user` FOREIGN KEY (`user_id`)
                    REFERENCES `users` (`id`) ON DELETE CASCADE
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }
};
