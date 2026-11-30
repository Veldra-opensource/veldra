<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Chat global : réactions rapides sur les messages, et mise sous silence
 * temporaire d'un membre par la modération.
 *
 * Les réactions disparaissent avec leur message (purge à 7 jours). Un silence
 * ne garde que sa date de fin : il n'y a rien à conserver une fois échu.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Réactions et silences du chat global';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `chat_reactions` (
                `message_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `emoji` VARCHAR(16) NOT NULL,
                PRIMARY KEY (`message_id`, `user_id`, `emoji`),
                CONSTRAINT `fk_chat_reactions_message`
                    FOREIGN KEY (`message_id`) REFERENCES `chat_messages` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_chat_reactions_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'CREATE TABLE `chat_mutes` (
                `user_id` INT UNSIGNED NOT NULL,
                `muted_until` DATETIME NOT NULL,
                PRIMARY KEY (`user_id`),
                CONSTRAINT `fk_chat_mutes_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `chat_reactions`');
        $connection->execute('DROP TABLE IF EXISTS `chat_mutes`');
    }
};
