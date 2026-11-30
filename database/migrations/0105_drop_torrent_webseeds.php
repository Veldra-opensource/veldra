<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Retrait des sources HTTP (webseeds) des torrents.
 *
 * La colonne avait été prévue pour qu'un torrent servi sans le moindre pair —
 * un catalogue ouvert, typiquement — ne soit pas pris pour du contenu perdu.
 * Elle n'a jamais été alimentée, et le site renonce à ce mécanisme : les
 * torrents publiés ici s'appuient sur leur essaim, pas sur une source HTTP.
 *
 * Conséquence assumée : la surveillance des essaims ne distingue plus un
 * torrent sans pair mais téléchargeable d'un torrent réellement mort.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Retrait de webseed_urls sur les torrents';
    }

    public function up(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `torrents` DROP COLUMN `webseed_urls`');
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
             ADD COLUMN `webseed_urls` TEXT NULL DEFAULT NULL AFTER `announce_urls`'
        );
    }
};
