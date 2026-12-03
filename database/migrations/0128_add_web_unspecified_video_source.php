<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Source vidéo « WEB (non précisé) ».
 *
 * Beaucoup de releases s'annoncent « WEB » sans dire s'il s'agit d'un WEB-DL
 * ou d'un WEBRip ; un outil d'envoi en masse ne peut alors que deviner. Le
 * fichier de données des seeders porte déjà la valeur, mais la production ne
 * rejoue que les migrations : c'est donc ici qu'elle doit naître.
 *
 * Les groupes visés sont les « Source » qui proposent WEB-DL, c'est-à-dire
 * toutes les catégories vidéo, sans toucher à la Source de la musique. La
 * valeur se range juste après WEBRip sans renuméroter les autres.
 */
return new class implements Migration {
    private const SLUG = 'web-non-precise';

    public function description(): string
    {
        return 'Source vidéo « WEB (non précisé) »';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            "INSERT IGNORE INTO `torrent_attribute_values` (`group_id`, `slug`, `name`, `position`)
             SELECT g.`id`, :slug, :name, COALESCE(webrip.`position`, webdl.`position`) + 5
             FROM `torrent_attribute_groups` g
             JOIN `torrent_attribute_values` webdl
                ON webdl.`group_id` = g.`id` AND webdl.`slug` = 'web-dl'
             LEFT JOIN `torrent_attribute_values` webrip
                ON webrip.`group_id` = g.`id` AND webrip.`slug` = 'webrip'
             WHERE g.`slug` = 'source'",
            ['slug' => self::SLUG, 'name' => 'WEB (non précisé)'],
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            "DELETE v FROM `torrent_attribute_values` v
             JOIN `torrent_attribute_groups` g ON g.`id` = v.`group_id`
             WHERE g.`slug` = 'source' AND v.`slug` = :slug",
            ['slug' => self::SLUG],
        );
    }
};
