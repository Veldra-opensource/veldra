<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Interdictions par module.
 *
 * Le staff peut suspendre un membre d'une activité précise sans restreindre
 * tout son compte : poster sur le forum, jouer aux mini-jeux, envoyer des
 * messages privés. Un membre peut cumuler les interdictions ; chacune porte
 * un motif et un auteur, comme une sanction (ANTI_ABUSE.md).
 *
 * Une seule ligne par (membre, module) : réinterdire réécrit le motif au lieu
 * de s'empiler.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Interdictions par module (forum, jeux, messagerie)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `module_bans` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `module` VARCHAR(20) NOT NULL,
                `reason` VARCHAR(500) NULL,
                `created_by` INT UNSIGNED NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_module_bans_user_module` (`user_id`, `module`),
                KEY `idx_module_bans_module` (`module`),
                CONSTRAINT `fk_module_bans_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_module_bans_staff`
                    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `module_bans`');
    }
};
