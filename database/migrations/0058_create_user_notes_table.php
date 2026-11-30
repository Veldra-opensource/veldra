<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Notes internes du staff sur les membres.
 *
 * FEATURES.md — Modération : « notes internes staff ». Semblables aux notes
 * sur les signalements, mais attachées à un membre plutôt qu'à un dossier.
 * Visibles du staff uniquement.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Notes internes du staff sur les membres';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `user_notes` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `author_id` INT UNSIGNED NOT NULL,
                `note` TEXT NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

                PRIMARY KEY (`id`),
                KEY `idx_user_notes_user` (`user_id`, `created_at`),

                CONSTRAINT `fk_user_notes_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_user_notes_author`
                    FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `user_notes`');
    }
};
