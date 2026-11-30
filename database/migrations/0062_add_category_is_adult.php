<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Catégorie adulte.
 *
 * `is_adult` marque une catégorie comme réservée aux adultes. La consultation
 * n'est pas interdite — le masquage est un choix de compte, pas une permission :
 * un membre qui l'active ne voit ni la catégorie dans la barre ni ses torrents
 * dans le catalogue, la recherche et les listes. Désactivé, tout est visible.
 *
 * Première application : la catégorie « XXX ». Comme pour `upload_permission`,
 * la catégorie est créée ici — une migration garantit sa présence là où le seed
 * n'a pas tourné.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Catégorie adulte et drapeau is_adult';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrent_categories`
             ADD COLUMN `is_adult` TINYINT(1) NOT NULL DEFAULT 0 AFTER `upload_permission`'
        );

        // Position juste après les catégories ordinaires de contenu, avant
        // « Autres ».
        $connection->execute(
            'INSERT INTO `torrent_categories` (`name`, `slug`, `position`, `parent_id`, `is_active`, `is_adult`)
             VALUES (:name, :slug, 70, NULL, 1, 1)
             ON DUPLICATE KEY UPDATE `is_adult` = VALUES(`is_adult`)',
            ['name' => 'XXX', 'slug' => 'xxx'],
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'DELETE FROM `torrent_categories` WHERE `slug` = :slug',
            ['slug' => 'xxx'],
        );

        $connection->execute(
            'ALTER TABLE `torrent_categories` DROP COLUMN `is_adult`'
        );
    }
};
