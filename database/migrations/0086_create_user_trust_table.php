<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Confiance interne d'un membre (ANTI_ABUSE.md).
 *
 * Score 0-1000 calculé par TrustScoreService à partir d'agrégats (ratio,
 * temps de seed, ancienneté, réputation, sanctions). Jamais affiché au
 * membre : c'est un outil de lecture pour le staff, consigné ici pour suivre
 * l'évolution sans recalculer tout l'historique.
 *
 * La colonne `risk_level` est un libellé court (excellent, good, medium, low,
 * critical) : la valeur exacte peut changer avec les pondérations, le niveau
 * de risque reste stable pour l'affichage.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Confiance interne par membre (trust score)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `user_trust` (
                `user_id` INT UNSIGNED NOT NULL,
                `trust_score` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `risk_level` VARCHAR(20) NOT NULL DEFAULT \'medium\',
                `positive_score` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `negative_score` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`user_id`),
                CONSTRAINT `fk_user_trust_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `user_trust`');
    }
};
