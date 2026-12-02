<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Date de mise en ligne d'un torrent.
 *
 * `created_at` date le dépôt ; un torrent validé plus tard doit pourtant
 * apparaître en tête du catalogue au moment où il devient visible. Les
 * torrents déjà en ligne reprennent la date de leur validation quand le
 * journal de modération la connaît, sinon leur date de dépôt.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Date de mise en ligne des torrents (tri du catalogue)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
                ADD COLUMN `published_at` DATETIME NULL AFTER `created_at`',
        );

        $connection->execute(
            "UPDATE `torrents` t
             SET t.`published_at` = COALESCE(
                 (SELECT MAX(m.`created_at`) FROM `moderation_log` m
                  WHERE m.`action` = 'torrent.approved'
                    AND m.`target_type` = 'torrent'
                    AND m.`target_id` = t.`id`),
                 t.`created_at`
             )
             WHERE t.`status` = 'active'",
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents` DROP COLUMN `published_at`',
        );
    }
};
