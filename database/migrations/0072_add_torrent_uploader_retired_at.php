<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Désengagement de l'uploader.
 *
 * Retirer sa publication la fait passer `removed` — sauf si d'autres membres
 * la seedent : dans ce cas elle reste au catalogue (le but est de garder la
 * release quoi qu'il arrive tant que quelqu'un la partage) et l'uploader se
 * désengage. `uploader_retired_at` date ce désengagement : la fiche ne montre
 * plus le pseudo comme responsable, et l'auteur ne peut plus modifier ni
 * retirer — la modération reprend la main.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Date de désengagement de l\'uploader sur un torrent conservé';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
             ADD COLUMN `uploader_retired_at` DATETIME NULL AFTER `uploader_id`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `torrents` DROP COLUMN `uploader_retired_at`');
    }
};
