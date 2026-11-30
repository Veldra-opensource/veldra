<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Messagerie privée : conversations, membres, messages, pièces jointes.
 *
 * Une conversation est un échange à deux (jamais de groupe) : elle porte un
 * objet optionnel, et chaque membre garde son propre état de lecture et
 * d'archivage. `last_read_message_id` évite les comparaisons de dates : un
 * message non lu est simplement un message d'identifiant supérieur au dernier
 * lu. Un message non lu ramène la conversation dans la boîte de réception des
 * deux membres (désarchivage).
 *
 * La suppression d'un message est l'acte de son auteur ; quitter une
 * conversation retire le membre, et purge tout quand il était le dernier.
 * Les pièces jointes sont des images recompressées en WebP (voir
 * ImageOptimizer) ; `message_id` reste NULL tant que le message n'est pas
 * publié, et les orphelins sont purgés par nettoyage périodique.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Tables de la messagerie privée';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `conversations` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `subject` VARCHAR(190) NOT NULL DEFAULT \'\',
                `last_message_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_conversations_last` (`last_message_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'CREATE TABLE `conversation_members` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `conversation_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `last_read_message_id` INT UNSIGNED NULL,
                `archived_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_conversation_members_pair` (`conversation_id`, `user_id`),
                KEY `idx_conversation_members_user` (`user_id`, `archived_at`),
                CONSTRAINT `fk_conversation_members_conversation`
                    FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_conversation_members_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'CREATE TABLE `messages` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `conversation_id` INT UNSIGNED NOT NULL,
                `sender_id` INT UNSIGNED NOT NULL,
                `content` TEXT NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_messages_conversation` (`conversation_id`, `id`),
                CONSTRAINT `fk_messages_conversation`
                    FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_messages_sender`
                    FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'CREATE TABLE `message_attachments` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `message_id` INT UNSIGNED NULL,
                `sender_id` INT UNSIGNED NOT NULL,
                `filename` VARCHAR(64) NOT NULL,
                `original_name` VARCHAR(190) NOT NULL,
                `mime` VARCHAR(64) NOT NULL,
                `size_bytes` INT UNSIGNED NOT NULL,
                `width` SMALLINT UNSIGNED NULL,
                `height` SMALLINT UNSIGNED NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_message_attachments_filename` (`filename`),
                KEY `idx_message_attachments_message` (`message_id`),
                KEY `idx_message_attachments_orphan` (`message_id`, `created_at`),
                CONSTRAINT `fk_message_attachments_message`
                    FOREIGN KEY (`message_id`) REFERENCES `messages` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_message_attachments_sender`
                    FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `message_attachments`');
        $connection->execute('DROP TABLE IF EXISTS `messages`');
        $connection->execute('DROP TABLE IF EXISTS `conversation_members`');
        $connection->execute('DROP TABLE IF EXISTS `conversations`');
    }
};
