<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Sources HTTP (webseeds) d'un torrent public.
 *
 * Un torrent peut être servi sans le moindre pair, par des sources HTTP
 * déclarées dans son `url-list` — c'est le cas de tous ceux d'archive.org,
 * dont l'essaim BitTorrent est vide par construction. Sans cette information,
 * la surveillance des essaims prendrait « zéro seedeur » pour « contenu
 * perdu » et retirerait des torrents parfaitement téléchargeables.
 *
 * Le dictionnaire `info` conservé par `TorrentMetainfoStore` ne porte pas ces
 * URLs : elles vivent à la racine du fichier, hors de la partie hachée.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Sources HTTP (webseeds) conservées avec le torrent';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
             ADD COLUMN `webseed_urls` TEXT NULL AFTER `announce_urls`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `torrents` DROP COLUMN `webseed_urls`');
    }
};
