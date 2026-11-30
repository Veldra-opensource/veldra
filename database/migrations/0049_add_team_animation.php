<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Animation d'une team.
 *
 * Le propriétaire choisit un effet parmi une liste blanche définie dans le
 * service : la colonne ne stocke qu'une clé (ex. `pulse`), jamais de CSS.
 * Les valeurs se limitent donc à ce que le site sait afficher.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Animation d\'une team';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `teams`
             ADD COLUMN `animation` VARCHAR(32) NULL DEFAULT NULL AFTER `color`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `teams` DROP COLUMN `animation`'
        );
    }
};
