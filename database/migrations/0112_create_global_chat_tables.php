<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Chat global des membres : quelques salons, des messages courts et éphémères.
 *
 * Aucune IP ni métadonnée de connexion : un message ne porte que son auteur,
 * son texte et sa date, et disparaît après la durée de rétention (Zero Log).
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Tables du chat global (salons et messages)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `chat_channels` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `slug` VARCHAR(32) NOT NULL,
                `name` VARCHAR(64) NOT NULL,
                `position` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `chat_channels_slug_unique` (`slug`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'CREATE TABLE `chat_messages` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `channel_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `content` VARCHAR(500) NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `chat_messages_channel_idx` (`channel_id`, `id`),
                KEY `chat_messages_created_idx` (`created_at`),
                CONSTRAINT `fk_chat_messages_channel`
                    FOREIGN KEY (`channel_id`) REFERENCES `chat_channels` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_chat_messages_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            "INSERT INTO `chat_channels` (`slug`, `name`, `position`) VALUES
                ('general', 'Général', 1),
                ('entraide', 'Entraide', 2)"
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `chat_messages`');
        $connection->execute('DROP TABLE IF EXISTS `chat_channels`');
    }
};
