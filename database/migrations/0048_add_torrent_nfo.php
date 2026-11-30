<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Fiche technique (NFO) d'un torrent.
 *
 * Stockée en texte plutôt qu'en fichier : un NFO se lit, se cherche et
 * s'affiche dans une page — le garder sur disque obligerait à le relire à
 * chaque survol et à gérer sa disparition séparément de celle du torrent.
 *
 * `nfo_source` distingue ce qui a été fourni par l'uploader de ce que le site a
 * reconstitué : un lecteur doit pouvoir savoir si la fiche vient du groupe de
 * release ou d'un assemblage automatique, qui n'engage personne.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Fiche technique NFO des torrents';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
             ADD COLUMN `nfo` MEDIUMTEXT NULL AFTER `description_rendered`,
             ADD COLUMN `nfo_source` ENUM(\'uploaded\', \'generated\') NULL AFTER `nfo`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents` DROP COLUMN `nfo_source`, DROP COLUMN `nfo`'
        );
    }
};
