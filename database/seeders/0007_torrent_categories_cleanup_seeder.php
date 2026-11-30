<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;

/**
 * Purge des catégories devenues obsolètes.
 *
 * Tourne après le seeder 0006 (qui réaffecte les torrents à leurs nouvelles
 * feuilles) : supprime toute catégorie qui ne fait plus partie de l'arbre du
 * seed. La contrainte RESTRICT protège les torrents encore rattachés — une
 * catégorie référencée n'est jamais supprimée par erreur.
 */
return static function (Connection $connection): int {
    $tree = (require __DIR__ . '/data/torrent_categories.php')();

    $slugs = array_column($tree, 'slug');

    if ($slugs === []) {
        return 0;
    }

    $placeholders = implode(',', array_fill(0, count($slugs), '?'));

    return $connection->execute(
        "DELETE FROM `torrent_categories`
         WHERE `slug` NOT IN ({$placeholders})
           AND NOT EXISTS (
               SELECT 1 FROM `torrents` t WHERE t.`category_id` = `torrent_categories`.`id`
           )",
        $slugs,
    );
};
