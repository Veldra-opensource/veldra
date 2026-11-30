<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Fichiers d'un torrent (contenu du fichier .torrent).
 *
 * L'arborescence est plate : chaque ligne est un chemin relatif (éventuellement
 * sous-dossier) et sa taille. `position` préserve l'ordre d'origine.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Fichiers des torrents';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `torrent_files` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `torrent_id` INT UNSIGNED NOT NULL,
                `path` VARCHAR(190) NOT NULL,
                `size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `is_padding` TINYINT(1) NOT NULL DEFAULT 0,
                `position` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `idx_torrent_files_torrent` (`torrent_id`, `position`),
                CONSTRAINT `fk_torrent_files_torrent`
                    FOREIGN KEY (`torrent_id`) REFERENCES `torrents` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `torrent_files`');
    }
};
