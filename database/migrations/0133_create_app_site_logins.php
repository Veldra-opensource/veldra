<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Ouverture du site dans Veldra Upload.
 *
 * Connecté par son jeton, Veldra Upload demande un code à usage unique
 * (60 secondes) qu'il présente à son navigateur intégré pour y ouvrir la
 * session du site. Seule l'empreinte du code est stockée.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Ouverture du site dans Veldra Upload (codes à usage unique)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `app_site_logins` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `code_hash` CHAR(64) NOT NULL,
                `expires_at` DATETIME NOT NULL,
                `used_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_app_site_hash` (`code_hash`),
                KEY `idx_app_site_user` (`user_id`),
                CONSTRAINT `fk_app_site_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `app_site_logins`');
    }
};
