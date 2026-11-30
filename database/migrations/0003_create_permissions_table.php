<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Permissions atomiques (DATABASE.md).
 *
 * Nommage "module.action" (torrent.upload, forum.moderate, admin.settings).
 * `module` sert au regroupement dans l'interface d'administration.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des permissions';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `permissions` (
                `id` SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(80) NOT NULL,
                `description` VARCHAR(255) NULL,
                `module` VARCHAR(50) NOT NULL DEFAULT "general",
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_permissions_name` (`name`),
                KEY `idx_permissions_module` (`module`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `permissions`');
    }
};
