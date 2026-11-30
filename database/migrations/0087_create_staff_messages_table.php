<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Messagerie interne du staff (chat).
 *
 * Un fil continu pour les échanges entre modérateurs, hors des messages
 * privés : visible uniquement par les rôles disposant de `staff.chat`. Le
 * contenu est conservé — une décision discutée doit pouvoir être relue — mais
 * jamais d'IP, ni d'horodatage de lecture (Zero Log) : on sait quand un
 * message a été écrit, pas qui l'a lu.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Chat interne du staff';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `staff_messages` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `author_id` INT UNSIGNED NOT NULL,
                `content` VARCHAR(2000) NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `staff_messages_created_at_idx` (`created_at`),
                CONSTRAINT `fk_staff_messages_author`
                    FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `staff_messages`');
    }
};
