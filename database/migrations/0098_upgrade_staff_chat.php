<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Upgrade du chat staff : chiffrement, présence, lectures.
 *
 * - `staff_messages.content` passe à TEXT pour accueillir le chiffré base64.
 * - `staff_chat_presence` : suivi de connexion et d'écriture en temps réel.
 * - `staff_chat_read` : dernière lue par chaque membre du staff.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Upgrade chat staff : chiffrement, présence, lectures';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            "ALTER TABLE `staff_messages`
             MODIFY COLUMN `content` TEXT NOT NULL"
        );

        $connection->execute(
            'CREATE TABLE `staff_chat_presence` (
                `user_id` INT UNSIGNED NOT NULL,
                `last_seen_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `typing_at` DATETIME DEFAULT NULL,
                PRIMARY KEY (`user_id`),
                CONSTRAINT `fk_staff_chat_presence_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'CREATE TABLE `staff_chat_read` (
                `user_id` INT UNSIGNED NOT NULL,
                `last_read_id` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`user_id`),
                CONSTRAINT `fk_staff_chat_read_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `staff_chat_read`');
        $connection->execute('DROP TABLE IF EXISTS `staff_chat_presence`');
        $connection->execute(
            "ALTER TABLE `staff_messages`
             MODIFY COLUMN `content` VARCHAR(2000) NOT NULL"
        );
    }
};
