<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Permissions individuelles.
 *
 * Accordées ou retirées à un compte précis, indépendamment de ses rôles
 * (DATABASE.md). `granted` à 0 permet de retirer une permission qu\'un rôle
 * accorde par ailleurs : le refus explicite l\'emporte toujours.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Permissions individuelles des utilisateurs';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `user_permissions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `permission_id` SMALLINT UNSIGNED NOT NULL,
                `granted` TINYINT(1) NOT NULL DEFAULT 1,
                `granted_by` INT UNSIGNED NULL,
                `reason` VARCHAR(255) NULL,
                `expires_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_user_permission` (`user_id`, `permission_id`),
                KEY `idx_user_permissions_permission` (`permission_id`),
                KEY `idx_user_permissions_expires` (`expires_at`),
                CONSTRAINT `fk_user_permissions_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_user_permissions_permission`
                    FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_user_permissions_granted_by`
                    FOREIGN KEY (`granted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `user_permissions`');
    }
};
