<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Blocage entre membres.
 *
 * Rien ne permettait de refuser les messages de quelqu'un. Sur un site privé
 * où l'on ne choisit pas ses voisins, c'est un besoin de base — et le seul
 * recours immédiat en attendant qu'un signalement soit traité.
 *
 * Le blocage est unilatéral et discret : le bloqué n'en est pas averti, et son
 * envoi échoue avec un message neutre. Le lui annoncer transformerait une
 * protection en provocation.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Blocage entre membres';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `user_blocks` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `blocked_id` INT UNSIGNED NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_user_block` (`user_id`, `blocked_id`),
                KEY `idx_blocks_blocked` (`blocked_id`),
                CONSTRAINT `fk_blocks_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_blocks_blocked`
                    FOREIGN KEY (`blocked_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `user_blocks`');
    }
};
