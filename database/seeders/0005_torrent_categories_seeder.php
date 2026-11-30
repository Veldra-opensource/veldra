<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;

/**
 * Catégories de torrents, hiérarchie multi-niveaux.
 *
 * Idempotent : chaque slug sert de clé stable. La structure vient du fichier
 * de données partagé `data/torrent_categories.php` (utilisé aussi par le
 * seeder 0007 pour purger les catégories obsolètes). L'insertion se fait
 * parents d'abord, les enfants pointant vers l'id de leur parent.
 */
return static function (Connection $connection): int {
    $tree = (require __DIR__ . '/data/torrent_categories.php')();

    $count = 0;

    /** @var callable(array<string, mixed>, ?int): void $insert */
    $insert = static function (array $node, ?int $parentId) use ($connection, &$insert, &$count): void {
        $connection->execute(
            'INSERT INTO `torrent_categories` (`name`, `slug`, `position`, `parent_id`, `upload_permission`, `is_adult`)
             VALUES (:name, :slug, :position, :parent, :permission, :adult)
             ON DUPLICATE KEY UPDATE
                `name` = VALUES(`name`),
                `position` = VALUES(`position`),
                `parent_id` = VALUES(`parent_id`),
                `upload_permission` = VALUES(`upload_permission`),
                `is_adult` = VALUES(`is_adult`)',
            [
                'name' => $node['name'],
                'slug' => $node['slug'],
                'position' => $node['position'],
                'parent' => $parentId,
                'permission' => $node['upload_permission'] ?? null,
                'adult' => isset($node['is_adult']) && (int) $node['is_adult'] === 1 ? 1 : 0,
            ],
        );

        ++$count;

        if (!isset($node['children']) || $node['children'] === []) {
            return;
        }

        $childParentId = (int) $connection->scalar(
            'SELECT `id` FROM `torrent_categories` WHERE `slug` = :slug',
            ['slug' => $node['slug']],
        );

        foreach ($node['children'] as $child) {
            $insert($child, $childParentId);
        }
    };

    foreach ($tree as $root) {
        $insert($root, null);
    }

    return $count;
};
