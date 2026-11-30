<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Pièces jointes du chat staff : images compressées en WebP.
 *
 * Chaque message peut avoir une image attachée. Le fichier est stocké
 * dans un dossier dédié (storage/uploads/staff-chat/), jamais mélangé
 * avec les autres uploads. La suppression du message cascade vers les
 * pièces jointes.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Pièces jointes du chat staff';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `staff_chat_attachments` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `message_id` INT UNSIGNED NOT NULL,
                `filename` VARCHAR(255) NOT NULL,
                `width` INT UNSIGNED DEFAULT NULL,
                `height` INT UNSIGNED DEFAULT NULL,
                `size_bytes` INT UNSIGNED DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `staff_chat_attachments_message_idx` (`message_id`),
                CONSTRAINT `fk_staff_chat_attachments_message`
                    FOREIGN KEY (`message_id`) REFERENCES `staff_messages` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `staff_chat_attachments`');
    }
};
