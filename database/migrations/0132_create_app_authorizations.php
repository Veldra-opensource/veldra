<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Autorisations d'application (« Se connecter avec Veldra »).
 *
 * Une application de bureau (Veldra Upload) obtient un jeton d'API sans que le
 * membre ne le copie à la main : il se connecte au site, accepte, et le site
 * délivre un code à usage unique que seule l'application qui a lancé la
 * demande peut échanger (PKCE : elle seule connaît le secret dont l'empreinte
 * `code_challenge` a été annoncée).
 *
 * Seule l'empreinte du code est stockée ; il expire en 2 minutes.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Autorisations d’application (connexion automatique de Veldra Upload)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `app_authorizations` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `client` VARCHAR(40) NOT NULL,
                `code_hash` CHAR(64) NOT NULL,
                `code_challenge` CHAR(43) NOT NULL,
                `expires_at` DATETIME NOT NULL,
                `used_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_app_auth_hash` (`code_hash`),
                KEY `idx_app_auth_user` (`user_id`),
                CONSTRAINT `fk_app_auth_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `app_authorizations`');
    }
};
