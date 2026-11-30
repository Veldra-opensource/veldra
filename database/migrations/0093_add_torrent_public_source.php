<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Support des torrents publics.
 *
 * Un membre peut publier un .torrent provenant d'un tracker public : le site
 * conserve alors ses URLs d'annonce d'origine (`announce_urls`) et les
 * compteurs agrégés que la tâche PublicScrapeTask rafraîchit depuis les
 * trackers publics (`public_seeders/leechers/completed`). À l'affichage, ces
 * compteurs s'additionnent à ceux du tracker privé — un torrent public reste
 * enregistré au tracker privé comme les autres, il ne fait que s'enrichir du
 * côté public. Le fichier ne porte aucune distinction visible.
 *
 * `is_public` est posé à la publication à partir du fichier (présence d'URLs
 * d'annonce et absence du drapeau « private ») ; il ne se corrige pas après.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Torrents publics : annonceurs d\'origine et compteurs externes';
    }

    public function up(Connection $connection): void
    {
        // Add each column individually only if it doesn't exist
        $cols = array_column($connection->select('SHOW COLUMNS FROM `torrents`'), 'Field');

        if (!in_array('is_public', $cols)) {
            $connection->execute(
                'ALTER TABLE `torrents` ADD COLUMN `is_public` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_exclusive`'
            );
        }
        if (!in_array('announce_urls', $cols)) {
            $connection->execute(
                'ALTER TABLE `torrents` ADD COLUMN `announce_urls` TEXT NULL AFTER `is_public`'
            );
        }
        if (!in_array('public_seeders', $cols)) {
            $connection->execute(
                'ALTER TABLE `torrents` ADD COLUMN `public_seeders` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `announce_urls`'
            );
        }
        if (!in_array('public_leechers', $cols)) {
            $connection->execute(
                'ALTER TABLE `torrents` ADD COLUMN `public_leechers` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `public_seeders`'
            );
        }
        if (!in_array('public_completed', $cols)) {
            $connection->execute(
                'ALTER TABLE `torrents` ADD COLUMN `public_completed` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `public_leechers`'
            );
        }
    }

    public function down(Connection $connection): void
    {
        $cols = array_column($connection->select('SHOW COLUMNS FROM `torrents`'), 'Field');

        foreach (['public_completed', 'public_leechers', 'public_seeders', 'announce_urls', 'is_public'] as $col) {
            if (in_array($col, $cols)) {
                $connection->execute("ALTER TABLE `torrents` DROP COLUMN `{$col}`");
            }
        }
    }
};
