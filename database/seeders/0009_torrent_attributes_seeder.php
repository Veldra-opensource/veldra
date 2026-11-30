<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Text\Slug;

/**
 * Groupes et valeurs d'attributs, par catégorie.
 *
 * Idempotent : les slugs servent de clés stables, si bien qu'ajouter une valeur
 * au fichier de données suffit à la voir apparaître au prochain passage, sans
 * toucher aux torrents déjà classés.
 *
 * Rien n'est supprimé ici. Retirer une valeur encore attribuée effacerait
 * silencieusement l'information portée par les torrents qui s'en servent : ce
 * ménage-là doit être décidé, pas subi au détour d'un seed.
 */
return static function (Connection $connection): int {
    $definitions = (require __DIR__ . '/data/torrent_attributes.php')();
    $count = 0;

    foreach ($definitions as $categorySlug => $groupes) {
        $categoryId = (int) $connection->scalar(
            'SELECT `id` FROM `torrent_categories` WHERE `slug` = :slug',
            ['slug' => $categorySlug],
        );

        if ($categoryId === 0) {
            continue;
        }

        $positionGroupe = 10;

        foreach ($groupes as $groupSlug => $groupe) {
            $connection->execute(
                'INSERT INTO `torrent_attribute_groups`
                    (`category_id`, `slug`, `name`, `is_multiple`, `is_required`, `position`)
                 VALUES (:category_id, :slug, :name, :multiple, :required, :position)
                 ON DUPLICATE KEY UPDATE
                    `name` = VALUES(`name`),
                    `is_multiple` = VALUES(`is_multiple`),
                    `is_required` = VALUES(`is_required`),
                    `position` = VALUES(`position`)',
                [
                    'category_id' => $categoryId,
                    'slug' => $groupSlug,
                    'name' => $groupe['name'],
                    'multiple' => ($groupe['multiple'] ?? false) ? 1 : 0,
                    'required' => ($groupe['required'] ?? false) ? 1 : 0,
                    'position' => $positionGroupe,
                ],
            );

            $groupId = (int) $connection->scalar(
                'SELECT `id` FROM `torrent_attribute_groups`
                 WHERE `category_id` = :category_id AND `slug` = :slug',
                ['category_id' => $categoryId, 'slug' => $groupSlug],
            );

            $positionValeur = 10;

            foreach ($groupe['values'] as $libelle) {
                $connection->execute(
                    'INSERT INTO `torrent_attribute_values` (`group_id`, `slug`, `name`, `position`)
                     VALUES (:group_id, :slug, :name, :position)
                     ON DUPLICATE KEY UPDATE
                        `name` = VALUES(`name`),
                        `position` = VALUES(`position`)',
                    [
                        'group_id' => $groupId,
                        'slug' => Slug::make($libelle),
                        'name' => $libelle,
                        'position' => $positionValeur,
                    ],
                );

                $positionValeur += 10;
                ++$count;
            }

            $positionGroupe += 10;
        }
    }

    return $count;
};
