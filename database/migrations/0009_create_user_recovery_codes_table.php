<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Codes de récupération de compte.
 *
 * Sans adresse email (FEATURES.md), un compte dont le mot de passe et le code
 * secret sont perdus serait irrécupérable. Un lot de codes à usage unique est
 * généré à l\'inscription et affiché une seule fois.
 *
 * Les codes sont hachés comme des mots de passe : une fuite de la base ne doit
 * pas donner accès aux comptes.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Codes de récupération de compte';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `user_recovery_codes` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `code_hash` VARCHAR(255) NOT NULL,
                `used_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_recovery_user` (`user_id`, `used_at`),
                CONSTRAINT `fk_recovery_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `user_recovery_codes`');
    }
};
