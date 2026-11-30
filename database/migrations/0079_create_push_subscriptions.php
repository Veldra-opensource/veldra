<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Abonnements Web Push.
 *
 * Un membre peut avoir plusieurs abonnements (un par navigateur/appareil). La
 * clé d'authentification VAPID est stockée en configuration, pas ici : c'est un
 * secret de l'application, pas une donnée par utilisateur.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des abonnements Web Push';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `push_subscriptions` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `endpoint` TEXT NOT NULL,
                `p256dh_key` VARCHAR(256) NOT NULL,
                `auth_key` VARCHAR(128) NOT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_push_user` (`user_id`),
                CONSTRAINT `fk_push_user` FOREIGN KEY (`user_id`)
                    REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );

        // Paramètre de configuration : la clé publique VAPID est exposée au
        // navigateur (ce n'est pas un secret), la clé privée reste dans .env.
        $connection->execute(
            'INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`, `description`)
             VALUES (:key, :value, :type, :group, :public, :description)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
            [
                'key' => 'push.vapid_public_key',
                'value' => '',
                'type' => 'string',
                'group' => 'push',
                'public' => 1,
                'description' => 'Clé publique VAPID pour Web Push (générée avec web-push-cmd)',
            ],
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `push_subscriptions`');
        $connection->execute(
            "DELETE FROM `settings` WHERE `key` = 'push.vapid_public_key'",
        );
    }
};