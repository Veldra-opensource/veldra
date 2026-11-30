<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Historique des restrictions par membre.
 *
 * Chaque changement de niveau de restriction est enregistré avec son auteur,
 * sa raison et son échéance éventuelle. Contrairement à users.restriction_level
 * qui ne conserve que l'état courant, cette table permet de reconstituer la
 * timeline complète des sanctions appliquées à un compte.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Historique des restrictions par membre';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `user_restrictions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `level` TINYINT UNSIGNED NOT NULL,
                `reason` VARCHAR(255) DEFAULT NULL,
                `set_by` INT UNSIGNED DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `expires_at` DATETIME DEFAULT NULL,
                `lifted_at` DATETIME DEFAULT NULL,
                `lifted_by` INT UNSIGNED DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_user_restrictions_user` (`user_id`, `created_at`),
                CONSTRAINT `fk_user_restrictions_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_user_restrictions_set_by`
                    FOREIGN KEY (`set_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
                CONSTRAINT `fk_user_restrictions_lifted_by`
                    FOREIGN KEY (`lifted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `user_restrictions`');
    }
};
