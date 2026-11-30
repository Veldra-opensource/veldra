<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Notes internes du staff sur les signalements.
 *
 * FEATURES.md — Modération : « notes internes staff ». Un signalement peut
 * recevoir plusieurs notes, visibles du staff uniquement : le signaleur ne les
 * voit jamais. Elles permettent de suivre un dossier dans le temps sans le
 * transformer en conversation.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Notes internes du staff sur les signalements';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `report_notes` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,

                -- Signalement commenté.
                `report_id` INT UNSIGNED NOT NULL,
                `author_id` INT UNSIGNED NOT NULL,
                `note` TEXT NOT NULL,

                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

                PRIMARY KEY (`id`),
                KEY `idx_report_notes_report` (`report_id`, `created_at`),

                CONSTRAINT `fk_report_notes_report`
                    FOREIGN KEY (`report_id`) REFERENCES `reports` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_report_notes_author`
                    FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `report_notes`');
    }
};
