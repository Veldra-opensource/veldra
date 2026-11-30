<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Historique d'essaim.
 *
 * Les compteurs actuels sont des photographies : quatre seedeurs maintenant,
 * et personne ne sait s'ils étaient douze la semaine dernière. Sans cette
 * mémoire, un torrent ne peut être signalé qu'une fois mort — jamais pendant
 * qu'il meurt, c'est-à-dire au seul moment où l'on pouvait encore agir.
 *
 * Trois nombres par torrent et par jour, rien d'autre. Ni compte, ni adresse,
 * ni pair identifiable : c'est une mesure de population, pas un journal
 * d'activité, et c'est ce qui la rend compatible avec le Zero Log.
 *
 * La clé primaire porte le couple torrent/jour : un second passage le même
 * jour corrige le relevé au lieu d'en empiler un deuxième.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Historique quotidien des essaims';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `torrent_swarm_history` (
                `torrent_id` INT UNSIGNED NOT NULL,
                `day` DATE NOT NULL,
                `seeders` INT UNSIGNED NOT NULL DEFAULT 0,
                `leechers` INT UNSIGNED NOT NULL DEFAULT 0,
                `public_seeders` INT UNSIGNED NOT NULL DEFAULT 0,
                `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`torrent_id`, `day`),
                KEY `idx_swarm_day` (`day`),
                CONSTRAINT `fk_swarm_torrent` FOREIGN KEY (`torrent_id`)
                    REFERENCES `torrents` (`id`) ON DELETE CASCADE
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `torrent_swarm_history`');
    }
};
