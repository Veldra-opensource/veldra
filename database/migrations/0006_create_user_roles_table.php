<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Rôles secondaires.
 *
 * Un utilisateur porte un rôle principal (users.primary_role_id) et peut
 * cumuler des rôles secondaires — VIP, Donateur, Uploader (DATABASE.md).
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Rôles secondaires des utilisateurs';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `user_roles` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `role_id` SMALLINT UNSIGNED NOT NULL,
                `granted_by` INT UNSIGNED NULL,
                `expires_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_user_role` (`user_id`, `role_id`),
                KEY `idx_user_roles_role` (`role_id`),
                KEY `idx_user_roles_expires` (`expires_at`),
                CONSTRAINT `fk_user_roles_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_user_roles_role`
                    FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_user_roles_granted_by`
                    FOREIGN KEY (`granted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `user_roles`');
    }
};
