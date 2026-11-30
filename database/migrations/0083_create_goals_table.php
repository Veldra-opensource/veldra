<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Objectifs proposés aux membres.
 *
 * Le staff définit des objectifs globaux (publier des torrents, seeder un
 * certain temps, atteindre un niveau…) ; le tableau de bord de chaque membre
 * montre sa progression vers la cible. `metric` décrit ce qui est compté,
 * `period` la fenêtre (« ever » = depuis toujours, « month »/« week » = mois
 * ou semaine en cours, réservé aux métriques comptables par date).
 *
 * `bonus_points` est une récompense optionnelle versée quand l'objectif est
 * atteint — idempotente grâce au registre bonus (motif "goal", objet
 * `goal:<id>`), jamais deux fois.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Objectifs proposés aux membres';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `goals` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `title` VARCHAR(190) NOT NULL,
                `description` VARCHAR(500) NULL,
                `metric` VARCHAR(30) NOT NULL,
                `target` DECIMAL(14,2) NOT NULL,
                `period` VARCHAR(10) NOT NULL DEFAULT \'ever\',
                `bonus_points` DECIMAL(14,2) NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_goals_active` (`is_active`, `sort_order`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `goals`');
    }
};
