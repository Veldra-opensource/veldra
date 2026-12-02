<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Sessions de l'application mobile, et réglages qui l'accompagnent.
 *
 * Une session mobile est un jeton délivré après la connexion à trois facteurs.
 * Seule son empreinte est stockée. Aucune adresse IP, aucune date de dernière
 * utilisation : la table dit qu'un appareil est connecté, pas ce qu'il fait
 * (politique Zero Log).
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Sessions de l’application mobile';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `mobile_sessions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `device_name` VARCHAR(60) NOT NULL,
                `token_hash` CHAR(64) NOT NULL,
                `expires_at` DATETIME NOT NULL,
                `revoked_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_mobile_session_hash` (`token_hash`),
                KEY `idx_mobile_sessions_user` (`user_id`, `revoked_at`),
                CONSTRAINT `fk_mobile_sessions_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $settings = [
            ['mobile.enabled', '1', 'boolean', 'mobile', 0, 'Application mobile : connexion autorisée'],
            ['mobile.session_days', '30', 'integer', 'mobile', 0, 'Application mobile : durée d’une session, en jours'],
        ];

        foreach ($settings as [$key, $value, $type, $group, $public, $description]) {
            $connection->execute(
                'INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`, `description`)
                 VALUES (:key, :value, :type, :group, :public, :description)
                 ON DUPLICATE KEY UPDATE `description` = VALUES(`description`)',
                [
                    'key' => $key,
                    'value' => $value,
                    'type' => $type,
                    'group' => $group,
                    'public' => $public,
                    'description' => $description,
                ],
            );
        }
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `mobile_sessions`');
        $connection->execute(
            "DELETE FROM `settings` WHERE `key` IN (
                'mobile.enabled', 'mobile.session_days'
            )",
        );
    }
};
