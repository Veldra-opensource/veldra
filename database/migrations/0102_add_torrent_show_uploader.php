<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Ajout de show_uploader sur les torrents.
 *
 * Permet à un membre qui publie au nom d'une team de choisir s'il affiche
 * son pseudo ou s'il reste anonyme. Par défaut (team sélectionnée), l'uploader
 * est anonyme. Individual upload n'est pas affecté.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Ajout de show_uploader sur les torrents';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
             ADD COLUMN `show_uploader` TINYINT(1) NOT NULL DEFAULT 1 AFTER `team_id`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents` DROP COLUMN `show_uploader`'
        );
    }
};
