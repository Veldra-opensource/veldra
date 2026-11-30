<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Attributs de classement des torrents.
 *
 * Remplace l'arbre de sous-catégories par une catégorie unique assortie
 * d'attributs indépendants. Un arbre force à hiérarchiser des dimensions qui ne
 * le sont pas : ranger « 1080p » sous « Qualité » sous « Films » interdit de
 * dire dans le même geste que la source est un BluRay et la piste en VOSTFR.
 * Des groupes parallèles laissent chaque dimension exister pour elle-même, et
 * rendent le filtrage combinable.
 *
 * Les torrents déjà classés dans une sous-catégorie sont remontés à leur
 * catégorie racine : leur qualité et leur genre étaient portés par la branche,
 * ils seront désormais portés par des attributs.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Attributs de classement des torrents';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `torrent_attribute_groups` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `category_id` INT UNSIGNED NOT NULL,
                `slug` VARCHAR(60) NOT NULL,
                `name` VARCHAR(80) NOT NULL,
                `is_multiple` TINYINT(1) NOT NULL DEFAULT 0,
                `is_required` TINYINT(1) NOT NULL DEFAULT 0,
                `position` INT UNSIGNED NOT NULL DEFAULT 100,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_group_slug` (`category_id`, `slug`),
                CONSTRAINT `fk_attr_group_category` FOREIGN KEY (`category_id`)
                    REFERENCES `torrent_categories` (`id`) ON DELETE CASCADE
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'CREATE TABLE `torrent_attribute_values` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `group_id` INT UNSIGNED NOT NULL,
                `slug` VARCHAR(60) NOT NULL,
                `name` VARCHAR(80) NOT NULL,
                `position` INT UNSIGNED NOT NULL DEFAULT 100,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_value_slug` (`group_id`, `slug`),
                CONSTRAINT `fk_attr_value_group` FOREIGN KEY (`group_id`)
                    REFERENCES `torrent_attribute_groups` (`id`) ON DELETE CASCADE
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'CREATE TABLE `torrent_attributes` (
                `torrent_id` INT UNSIGNED NOT NULL,
                `value_id` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`torrent_id`, `value_id`),
                KEY `idx_attr_value` (`value_id`),
                CONSTRAINT `fk_attr_torrent` FOREIGN KEY (`torrent_id`)
                    REFERENCES `torrents` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_attr_value` FOREIGN KEY (`value_id`)
                    REFERENCES `torrent_attribute_values` (`id`) ON DELETE CASCADE
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        // Remontée des torrents vers leur catégorie racine. La boucle suit la
        // chaîne parent par parent : l'arbre compte trois niveaux, et une
        // requête récursive serait plus obscure pour le même résultat.
        for ($niveau = 0; $niveau < 8; ++$niveau) {
            $modifiees = $connection->execute(
                'UPDATE `torrents` t
                 JOIN `torrent_categories` c ON c.`id` = t.`category_id`
                 SET t.`category_id` = c.`parent_id`
                 WHERE c.`parent_id` IS NOT NULL'
            );

            if ($modifiees === 0) {
                break;
            }
        }

        // Les sous-catégories n'ont plus d'emploi : ce qu'elles disaient est
        // désormais dit par les attributs.
        $connection->execute('DELETE FROM `torrent_categories` WHERE `parent_id` IS NOT NULL');
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `torrent_attributes`');
        $connection->execute('DROP TABLE IF EXISTS `torrent_attribute_values`');
        $connection->execute('DROP TABLE IF EXISTS `torrent_attribute_groups`');
    }
};
