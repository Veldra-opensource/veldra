<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Rôles (DATABASE.md).
 *
 * Les rôles ne sont pas codés en dur : ils vivent en base et sont modifiables
 * depuis l'administration. `priority` porte la hiérarchie — un rôle ne peut
 * jamais agir sur un rôle de priorité supérieure ou égale.
 *
 * `is_system` protège les rôles structurels (Propriétaire, Visiteur, Membre)
 * contre une suppression depuis l'interface, qui casserait l'application.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des rôles';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `roles` (
                `id` SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(50) NOT NULL,
                `display_name` VARCHAR(80) NOT NULL,
                `description` VARCHAR(255) NULL,
                `color` CHAR(7) NOT NULL DEFAULT "#8b949e",
                `priority` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `level` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `is_staff` TINYINT(1) NOT NULL DEFAULT 0,
                `is_system` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_roles_name` (`name`),
                KEY `idx_roles_priority` (`priority`),
                KEY `idx_roles_staff` (`is_staff`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `roles`');
    }
};
