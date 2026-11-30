<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Publication directe par team.
 *
 * Une team marquée publie sans passer par la file de validation, même pour
 * un membre qui n'a pas individuellement la permission
 * `torrent.publish_direct` (TorrentPublishService).
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Publication directe par team';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `teams`
             ADD COLUMN `publish_direct` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `animation`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `teams` DROP COLUMN `publish_direct`');
    }
};
