<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Paramètres du site modifiables depuis l'administration.
 *
 * Complète config/ sans le remplacer : config/ porte ce qui relève du
 * déploiement (identifiants, chemins), cette table ce que le staff peut changer
 * à chaud (nom du site, inscriptions ouvertes, freeleech global).
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des paramètres du site';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `settings` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `key` VARCHAR(100) NOT NULL,
                `value` TEXT NULL,
                `type` ENUM("string", "integer", "boolean", "json") NOT NULL DEFAULT "string",
                `group` VARCHAR(50) NOT NULL DEFAULT "general",
                `description` VARCHAR(255) NULL,
                `is_public` TINYINT(1) NOT NULL DEFAULT 0,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_settings_key` (`key`),
                KEY `idx_settings_group` (`group`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `settings`');
    }
};
