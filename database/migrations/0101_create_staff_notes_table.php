<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Notes partagées du staff — tableau de bord à côté du chat.
 *
 * Contrairement au chat (fil conversationnel), les notes sont des
 * post-it persistants : un staff y inscrit ce qui doit rester visible
 * pour tous — un contexte, un rappel, une procédure. Elles ne s'effacent
 * pas automatiquement.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Notes partagées du staff';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `staff_notes` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `author_id` INT UNSIGNED DEFAULT NULL,
                `title` VARCHAR(190) NOT NULL,
                `content` TEXT NOT NULL,
                `color` VARCHAR(20) NOT NULL DEFAULT \'default\',
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_staff_notes_created` (`created_at`),
                CONSTRAINT `fk_staff_notes_author`
                    FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `staff_notes`');
    }
};
