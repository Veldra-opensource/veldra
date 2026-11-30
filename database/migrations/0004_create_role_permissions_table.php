<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Liaison rôles ↔ permissions.
 *
 * Suppression en cascade : retirer un rôle ou une permission ne doit jamais
 * laisser d'attribution orpheline, qui deviendrait un droit fantôme.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Liaison rôles / permissions';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `role_permissions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `role_id` SMALLINT UNSIGNED NOT NULL,
                `permission_id` SMALLINT UNSIGNED NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_role_permission` (`role_id`, `permission_id`),
                KEY `idx_role_permissions_permission` (`permission_id`),
                CONSTRAINT `fk_role_permissions_role`
                    FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_role_permissions_permission`
                    FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `role_permissions`');
    }
};
