<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Avertissements émis par la modération.
 *
 * ANTI_ABUSE.md prévoit une sanction progressive : les avertissements ne
 * bannissent pas, ils documentent un comportement et expirent. La table suit le
 * schéma du document (user_id, level, reason, created_at, expires_at) et ajoute
 * la traçabilité exigée par « Protection contre abus staff » : qui a émis,
 * qui a levé, quand.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Avertissements émis par la modération';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `user_warnings` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,

                -- Membre averti.
                `user_id` INT UNSIGNED NOT NULL,

                -- Gravité : 1 = rappel, 2 = avertissement, 3 = avertissement sévère.
                `level` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                `reason` VARCHAR(255) NOT NULL,

                -- Émetteur : membre du staff.
                `issued_by` INT UNSIGNED NOT NULL,
                `issued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

                -- Levée d\'office par l\'expiration, ou à la main par un
                -- modérateur. `revoked_at` NULL tant que l\'avertissement court.
                `expires_at` DATETIME NULL,
                `revoked_at` DATETIME NULL,
                `revoked_by` INT UNSIGNED NULL,

                PRIMARY KEY (`id`),
                KEY `idx_warnings_user` (`user_id`, `revoked_at`, `expires_at`),
                KEY `idx_warnings_issued` (`issued_at`),

                CONSTRAINT `fk_warnings_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_warnings_issuer`
                    FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_warnings_revoker`
                    FOREIGN KEY (`revoked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `user_warnings`');
    }
};
