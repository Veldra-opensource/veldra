<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Événements et concours communautaires.
 *
 * Le staff ouvre un concours sur une période bornée ; le classement est
 * calculé sur des comptages datés — publications, messages de forum,
 * commentaires, points bonus gagnés. Aucune métrique exigeant un historique
 * temporel (seedtime, volume uploadé sur la période) : la Zero Log interdit
 * de conserver ces séries, et un concours mesuré sur un cumul ne pourrait
 * profiter qu'aux anciens comptes (FEATURES.md).
 *
 * `status` : upcoming → active → ended (les transitions de dates sont
 * calculées à la volée, "cancelled" est la seule décision explicite stockée).
 * `rewarded_at` garantit que le crédit des prix (motif bonus "event") n'est
 * versé qu'une fois.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Événements et concours communautaires';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `events` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `type` VARCHAR(30) NOT NULL,
                `title` VARCHAR(190) NOT NULL,
                `description` TEXT NULL,
                `starts_at` DATETIME NOT NULL,
                `ends_at` DATETIME NOT NULL,
                `prize_first` DECIMAL(14,2) NULL,
                `prize_second` DECIMAL(14,2) NULL,
                `prize_third` DECIMAL(14,2) NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT \'upcoming\',
                `rewarded_at` DATETIME NULL,
                `created_by` INT UNSIGNED NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_events_status` (`status`, `ends_at`),
                CONSTRAINT `fk_events_creator`
                    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `events`');
    }
};
