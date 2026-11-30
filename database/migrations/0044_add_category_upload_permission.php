<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Catégories réservées à la publication.
 *
 * `upload_permission` nomme la permission exigée pour publier dans une
 * catégorie. NULL — le cas courant — signifie « ouverte à tout membre autorisé
 * à publier ». La colonne ne touche pas la consultation : une catégorie
 * réservée reste visible et navigable, seul le dépôt y est restreint.
 *
 * Décrire la règle par une permission plutôt que par un rôle ou un drapeau
 * « admin » suit DATABASE.md : les droits se donnent par permission, et une
 * seconde catégorie réservée demain n'exigera pas une ligne de code de plus.
 *
 * Première application : « Notre logiciel », le client officiel d'Veldra.
 * Une release qui se présente comme le logiciel du site engage la confiance de
 * tous ceux qui l'installent — elle ne peut venir que du staff.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Catégories réservées à la publication';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrent_categories`
             ADD COLUMN `upload_permission` VARCHAR(60) NULL AFTER `is_active`'
        );

        // Position élevée : la catégorie se range en dernier, à droite des
        // catégories ordinaires.
        $connection->execute(
            'INSERT INTO `torrent_categories` (`name`, `slug`, `position`, `parent_id`, `is_active`, `upload_permission`)
             VALUES (:name, :slug, 900, NULL, 1, :permission)
             ON DUPLICATE KEY UPDATE `upload_permission` = VALUES(`upload_permission`)',
            [
                'name' => 'Notre logiciel',
                'slug' => 'notre-logiciel',
                'permission' => 'admin.access',
            ],
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'DELETE FROM `torrent_categories` WHERE `slug` = :slug',
            ['slug' => 'notre-logiciel'],
        );

        $connection->execute(
            'ALTER TABLE `torrent_categories` DROP COLUMN `upload_permission`'
        );
    }
};
