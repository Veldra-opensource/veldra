<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Date du dernier relevé public, et mémoire des trackers muets.
 *
 * Le relevé prenait tous les torrents publics d'un coup, triés par
 * identifiant. Mesuré : 5,5 secondes par torrent, annonceurs interrogés un par
 * un. À dix mille torrents, un passage complet demande quinze heures — pour
 * une tâche programmée toutes les quinze minutes.
 *
 * Le verrou de l'ordonnanceur évitait l'empilement, mais pas le vrai défaut :
 * le tri par identifiant faisait toujours recommencer par les mêmes, et les
 * torrents les plus récents n'étaient jamais relevés. Ils restaient à zéro
 * seedeur indéfiniment, sans que rien ne le signale.
 *
 * `public_scraped_at` permet de prendre à chaque passage les plus anciennement
 * relevés : chacun revient à son tour, et la charge ne dépend plus de la
 * taille du catalogue.
 *
 * `tracker_probes` retient quels hôtes répondent encore. Sur une collection
 * réelle, quatre trackers sur une trentaine sont vivants : les autres coûtent
 * leur délai d'attente à chaque passage, pour rien.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Rotation du relevé public et mémoire des trackers muets';
    }

    public function up(Connection $connection): void
    {
        // Add is_public and public_completed if they don't exist (needed for the index)
        $columns = $connection->select('SHOW COLUMNS FROM `torrents` LIKE \'is_public\'');
        if ($columns === []) {
            $connection->execute(
                'ALTER TABLE `torrents`
                    ADD COLUMN `is_public` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_exclusive`,
                    ADD COLUMN `public_completed` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `is_public`'
            );
        }

        $connection->execute(
            'ALTER TABLE `torrents`
                ADD COLUMN `public_scraped_at` DATETIME NULL DEFAULT NULL AFTER `public_completed`,
                ADD INDEX `idx_torrents_public_scrape` (`is_public`, `status`, `public_scraped_at`)'
        );

        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `tracker_probes` (
                `host` VARCHAR(190) NOT NULL,
                `failures` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `last_ok_at` DATETIME NULL DEFAULT NULL,
                `last_try_at` DATETIME NOT NULL,
                PRIMARY KEY (`host`),
                KEY `idx_tracker_probes_state` (`failures`, `last_try_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `tracker_probes`');
        $connection->execute(
            'ALTER TABLE `torrents`
                DROP INDEX `idx_torrents_public_scrape`,
                DROP COLUMN `public_scraped_at`'
        );
    }
};
