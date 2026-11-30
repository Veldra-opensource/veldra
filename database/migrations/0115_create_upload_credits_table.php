<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Registre de l'upload crédité : chaque ajout au compteur `credited_upload`
 * (crédit de départ, achat en boutique) avec sa date, pour que la page du
 * ratio explique d'où vient chaque giga-octet.
 *
 * L'historique existant est reconstitué : les achats depuis le registre des
 * points (au tarif actuel), le reste du crédit comme crédit de départ, daté
 * de l'inscription.
 */
return new class implements Migration {
    private const GIGABYTE = 1_073_741_824;

    public function description(): string
    {
        return 'Registre de l\'upload crédité (crédit de départ, achats)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `upload_credits` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `bytes` BIGINT UNSIGNED NOT NULL,
                `source` VARCHAR(20) NOT NULL,
                `points` DECIMAL(14,2) NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_upload_credits_user` (`user_id`, `created_at`),
                CONSTRAINT `fk_upload_credits_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $tarif = (float) ($connection->selectOne(
            "SELECT `value` FROM `settings` WHERE `key` = 'bonus.points_per_gb'"
        )['value'] ?? 10);
        $tarif = $tarif > 0 ? $tarif : 10.0;

        $connection->execute(
            "INSERT INTO `upload_credits` (`user_id`, `bytes`, `source`, `points`, `created_at`)
             SELECT `user_id`, ROUND(-`delta` / :tarif) * :go, 'shop', -`delta`, `created_at`
             FROM `bonus_events`
             WHERE `reason` = 'spend' AND `subject_type` = 'ratio' AND `delta` < 0",
            ['tarif' => $tarif, 'go' => self::GIGABYTE],
        );

        $connection->execute(
            "INSERT INTO `upload_credits` (`user_id`, `bytes`, `source`, `created_at`)
             SELECT u.`id`, u.`credited_upload` - COALESCE(a.`total`, 0), 'signup', u.`created_at`
             FROM `users` u
             LEFT JOIN (
                 SELECT `user_id`, SUM(`bytes`) AS `total` FROM `upload_credits` GROUP BY `user_id`
             ) a ON a.`user_id` = u.`id`
             WHERE u.`credited_upload` > COALESCE(a.`total`, 0)"
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `upload_credits`');
    }
};
