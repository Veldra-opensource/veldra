<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Codes de connexion par QR code pour l'application mobile.
 *
 * Un code ne sert qu'une fois et expire en 2 minutes. Seule son empreinte
 * est stockée : la table ne permet pas de se connecter à la place du membre.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Connexion de l’application mobile par QR code';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `mobile_qr_logins` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `code_hash` CHAR(64) NOT NULL,
                `expires_at` DATETIME NOT NULL,
                `used_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_mobile_qr_hash` (`code_hash`),
                KEY `idx_mobile_qr_user` (`user_id`),
                CONSTRAINT `fk_mobile_qr_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `mobile_qr_logins`');
    }
};
