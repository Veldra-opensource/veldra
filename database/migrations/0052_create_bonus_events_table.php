<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Registre des mouvements de points bonus.
 *
 * `users.bonus_points` était une colonne inerte : rien ne la nourrissait. Les
 * points deviennent une monnaie interne (FEATURES.md) et, comme la réputation,
 * ils reposent sur un registre dont la colonne n'est qu'un cache recalculable.
 *
 * Le motif « seed » enregistre la base de seed qui a justifié le gain dans
 * `subject_id` : relancer le calcul avec le même temps de seed ne peut pas
 * rapporter deux fois (unicité), et seul le delta depuis la dernière base
 * rapporte à nouveau.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Registre des mouvements de points bonus';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `bonus_events` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,

                -- Bénéficiaire du mouvement.
                `user_id` INT UNSIGNED NOT NULL,

                -- Gain (positif) ou dépense (négatif).
                `delta` DECIMAL(14,2) NOT NULL,
                `reason` VARCHAR(40) NOT NULL,

                -- Objet concerné : pour "seed", `subject_id` est le temps de
                -- seed (en secondes) qui a justifié ce gain — il sert de base
                -- pour ne récompenser que le temps ajouté ensuite.
                `subject_type` VARCHAR(30) NULL,
                `subject_id` INT UNSIGNED NULL,

                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_bonus_event` (`user_id`, `reason`, `subject_type`, `subject_id`),
                KEY `idx_bonus_user` (`user_id`, `created_at`),
                KEY `idx_bonus_subject` (`subject_type`, `subject_id`),

                CONSTRAINT `fk_bonus_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        // Le cache démarre à zéro : le registre fait foi désormais.
        $connection->execute('UPDATE `users` SET `bonus_points` = 0');
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `bonus_events`');
    }
};
