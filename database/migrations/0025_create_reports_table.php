<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Signalements.
 *
 * Les permissions `moderation.view_reports` et `moderation.handle_reports`
 * étaient créées et attribuées aux modérateurs depuis le début, sans qu'aucune
 * fonctionnalité n'y réponde : des droits qui ne menaient nulle part.
 *
 * Le signalement est volontairement générique (`subject_type` / `subject_id`)
 * plutôt qu'une table par module : le forum, la messagerie et demain les
 * torrents partagent la même file de traitement, et le staff n'a qu'un seul
 * endroit à surveiller.
 *
 * L'unicité par (signaleur, objet) empêche d'inonder la file en signalant dix
 * fois le même message.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des signalements';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `reports` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `reporter_id` INT UNSIGNED NOT NULL,

                `subject_type` ENUM("forum_post", "forum_topic", "message", "user") NOT NULL,
                `subject_id` INT UNSIGNED NOT NULL,

                `reason` VARCHAR(30) NOT NULL,
                `details` TEXT NULL,

                `status` ENUM("open", "handled", "rejected") NOT NULL DEFAULT "open",
                `handled_by` INT UNSIGNED NULL,
                `handled_at` DATETIME NULL,
                `resolution` VARCHAR(255) NULL,

                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_report_once` (`reporter_id`, `subject_type`, `subject_id`),
                KEY `idx_reports_status` (`status`, `created_at`),
                KEY `idx_reports_subject` (`subject_type`, `subject_id`),

                CONSTRAINT `fk_reports_reporter`
                    FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,

                -- Le modérateur peut partir sans effacer la trace du traitement.
                CONSTRAINT `fk_reports_handler`
                    FOREIGN KEY (`handled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `reports`');
    }
};
