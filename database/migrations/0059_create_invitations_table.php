<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Invitations.
 *
 * Trois réglages du site supposaient ce système depuis le début
 * (`site.invite_only`, `user.default_invites`, permission `user.invite`) sans
 * qu'aucune table ne l'implémente : les activer ne produisait rien. Voici la
 * pièce manquante.
 *
 * Le code est stocké en clair et non haché, contrairement aux secrets de
 * connexion : une invitation doit pouvoir être relue par son émetteur pour la
 * transmettre à nouveau, et elle ne protège rien d'autre qu'elle-même. Elle est
 * à usage unique, expirable, et révocable tant qu'elle n'a pas servi.
 *
 * `used_by` conserve qui l'a utilisée : sur un tracker privé, savoir qui a fait
 * entrer qui est ce qui permet de remonter une chaîne d'abus.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Invitations';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `invitations` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `code` CHAR(32) NOT NULL,
                `created_by` INT UNSIGNED NOT NULL,
                `used_by` INT UNSIGNED NULL,
                `note` VARCHAR(190) NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `expires_at` DATETIME NULL,
                `used_at` DATETIME NULL,
                `revoked_at` DATETIME NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_invitation_code` (`code`),
                KEY `idx_invitation_creator` (`created_by`, `created_at`),
                CONSTRAINT `fk_invitation_creator` FOREIGN KEY (`created_by`)
                    REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_invitation_user` FOREIGN KEY (`used_by`)
                    REFERENCES `users` (`id`) ON DELETE SET NULL
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        // Crédit d'invitations d'un membre. Sur la table `users` plutôt que
        // dans une table dédiée : c'est un compteur, pas un historique — les
        // mouvements se lisent dans `invitations`.
        $connection->execute(
            'ALTER TABLE `users`
             ADD COLUMN `invites` SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER `bonus_points`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `invitations`');
        $connection->execute('ALTER TABLE `users` DROP COLUMN `invites`');
    }
};
