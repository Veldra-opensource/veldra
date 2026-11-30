<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Comptes utilisateurs.
 *
 * Authentification sans email (FEATURES.md) : pseudo, mot de passe et code
 * secret numérique. Les deux secrets sont hachés en Argon2id et ne sont jamais
 * stockés en clair.
 *
 * Politique Zero Log (SECURITY.md) : aucune colonne d'IP, d'appareil, de
 * dernière connexion ni d'historique de navigation. Les compteurs présents
 * (`uploaded`, `downloaded`, `seedtime_seconds`) sont des agrégats nécessaires
 * au ratio et au trust score, pas une trace d'activité.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des utilisateurs';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `users` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,

                -- Pseudo affiché, et sa forme canonique en minuscules qui porte
                -- l\'unicité : "Atlas" et "atlas" ne doivent pas coexister.
                `username` VARCHAR(32) NOT NULL,
                `username_canonical` VARCHAR(32) NOT NULL,

                `password_hash` VARCHAR(255) NOT NULL,
                `secret_code_hash` VARCHAR(255) NOT NULL,

                -- Clé d\'announce. Le tracker en détient sa propre copie
                -- (TRACKER_ENGINE.md) ; le web la conserve pour générer les
                -- fichiers .torrent.
                `passkey` CHAR(64) NOT NULL,

                `primary_role_id` SMALLINT UNSIGNED NOT NULL,

                -- Compteurs de partage, en octets.
                `uploaded` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `downloaded` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `seedtime_seconds` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `bonus_points` DECIMAL(14,2) NOT NULL DEFAULT 0.00,

                -- Progression (FEATURES.md).
                `experience` INT UNSIGNED NOT NULL DEFAULT 0,
                `level` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
                `reputation` INT NOT NULL DEFAULT 0,

                -- Niveau de restriction 0 à 5 (ANTI_ABUSE.md). Aucun compte
                -- n\'est supprimé : il est restreint, et peut être réhabilité.
                `restriction_level` TINYINT UNSIGNED NOT NULL DEFAULT 0,

                -- Personnalisation du profil.
                `avatar_path` VARCHAR(255) NULL,
                `banner_path` VARCHAR(255) NULL,
                `signature` TEXT NULL,
                `theme` VARCHAR(20) NOT NULL DEFAULT "dark",

                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_users_canonical` (`username_canonical`),
                UNIQUE KEY `uniq_users_passkey` (`passkey`),
                KEY `idx_users_role` (`primary_role_id`),
                KEY `idx_users_restriction` (`restriction_level`),
                KEY `idx_users_created` (`created_at`),

                -- RESTRICT : supprimer un rôle encore porté par des comptes
                -- doit échouer plutôt que de laisser des utilisateurs sans rôle.
                CONSTRAINT `fk_users_role`
                    FOREIGN KEY (`primary_role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `users`');
    }
};
