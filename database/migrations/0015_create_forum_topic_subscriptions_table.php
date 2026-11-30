<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Abonnements aux sujets.
 *
 * L'abonné est notifié à chaque nouvelle réponse (NotificationService). L'état
 * est stocké en base et non dans le navigateur : il suit le compte, pas
 * l'appareil.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des abonnements aux sujets';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `forum_topic_subscriptions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `topic_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_forum_subscription` (`topic_id`, `user_id`),
                KEY `idx_forum_subscriptions_user` (`user_id`),
                CONSTRAINT `fk_forum_subscriptions_topic`
                    FOREIGN KEY (`topic_id`) REFERENCES `forum_topics` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_forum_subscriptions_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `forum_topic_subscriptions`');
    }
};
