<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Identifiants externes des torrents (TMDB, IMDB, TVDB).
 *
 * Ces colonnes permettent à l'API Torznab de répondre aux recherches par ID
 * qu'envoient Radarr et Sonarr : un film est identifié par son ID TMDB ou
 * IMDB, une série par son ID TVDB. Sans ces colonnes, le site ne pourrait
 * être trouvé que par titre — moins fiable, et jamais en premier dans
 * l'écosystème *arr.
 *
 * Les colonnes sont nullable : les torrents publiés avant cette migration ou
 * sans correspondance dans les APIs externes n'ont pas d'ID, et la recherche
 * Torznab retombe alors sur le titre.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Identifiants externes (TMDB, IMDB, TVDB) sur les torrents pour Torznab';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
             ADD `tmdb_id` INT UNSIGNED NULL DEFAULT NULL AFTER `info_hash`,
             ADD `imdb_id` VARCHAR(20) NULL DEFAULT NULL AFTER `tmdb_id`,
             ADD `tvdb_id` INT UNSIGNED NULL DEFAULT NULL AFTER `imdb_id`,
             ADD KEY `idx_torrents_tmdb` (`tmdb_id`),
             ADD KEY `idx_torrents_imdb` (`imdb_id`),
             ADD KEY `idx_torrents_tvdb` (`tvdb_id`)'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
             DROP KEY `idx_torrents_tmdb`,
             DROP KEY `idx_torrents_imdb`,
             DROP KEY `idx_torrents_tvdb`,
             DROP `tvdb_id`,
             DROP `imdb_id`,
             DROP `tmdb_id`'
        );
    }
};