<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Réactions aux messages.
 *
 * Un utilisateur ne réagit qu'une seule fois par message et par type : la clé
 * d'unicité le garantit. Chaque réaction positive ajoute un point de
 * réputation à l'auteur du message (FEATURES.md) — le retrait la soustrait.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des réactions aux messages';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `forum_post_reactions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `post_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `reaction` VARCHAR(20) NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_forum_reaction` (`post_id`, `user_id`, `reaction`),
                KEY `idx_forum_reactions_user` (`user_id`),
                CONSTRAINT `fk_forum_reactions_post`
                    FOREIGN KEY (`post_id`) REFERENCES `forum_posts` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_forum_reactions_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `forum_post_reactions`');
    }
};
