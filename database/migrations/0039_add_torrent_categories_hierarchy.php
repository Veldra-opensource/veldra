<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Hiérarchie des catégories de torrents.
 *
 * `parent_id` référence `torrent_categories.id` : une catégorie de niveau 0
 * porte `parent_id` NULL, ses sous-catégories pointent vers elle. Un torrent
 * appartient toujours à une feuille ou à un parent ; filtrer un parent inclut
 * ses sous-catégories.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Hiérarchie des catégories de torrents';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrent_categories`
             ADD COLUMN `parent_id` INT UNSIGNED NULL DEFAULT NULL AFTER `position`,
             ADD KEY `idx_torrent_categories_parent` (`parent_id`),
             ADD CONSTRAINT `fk_torrent_categories_parent`
                 FOREIGN KEY (`parent_id`) REFERENCES `torrent_categories` (`id`)
                 ON DELETE CASCADE ON UPDATE CASCADE'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrent_categories`
             DROP FOREIGN KEY `fk_torrent_categories_parent`,
             DROP KEY `idx_torrent_categories_parent`,
             DROP COLUMN `parent_id`'
        );
    }
};
