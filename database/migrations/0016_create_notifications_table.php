<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Notifications utilisateur.
 *
 * Notification par événement : nouvelle réponse de forum, mention, et demain
 * messages privés, récompenses. La notification est un fait ponctuel porté par
 * le compte, pas un historique de navigation — elle n'enfreint pas la politique
 * Zero Log (SECURITY.md).
 *
 * `subject_type` / `subject_id` rattachent la notification à l'objet d'origine
 * (sujet, message) sans clé étrangère : l'objet peut être supprimé sans faire
 * tomber la notification.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des notifications';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `notifications` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `actor_id` INT UNSIGNED NULL,
                `type` VARCHAR(50) NOT NULL,
                `title` VARCHAR(190) NOT NULL,
                `url` VARCHAR(255) NOT NULL,
                `subject_type` VARCHAR(40) NULL,
                `subject_id` INT UNSIGNED NULL,
                `is_read` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_notifications_user` (`user_id`, `is_read`, `created_at`),
                CONSTRAINT `fk_notifications_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_notifications_actor`
                    FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `notifications`');
    }
};
