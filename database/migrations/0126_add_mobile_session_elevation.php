<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Élévation des sessions mobiles pour l'administration.
 *
 * Un téléphone se perd ou se prête : une session mobile ouverte ne suffit pas
 * à administrer. Le code secret doit être ressaisi, et la preuve ne vaut que
 * quelques minutes (`elevated_until`), pour cette seule session.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Élévation des sessions mobiles (administration)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `mobile_sessions` ADD COLUMN `elevated_until` DATETIME NULL AFTER `expires_at`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `mobile_sessions` DROP COLUMN `elevated_until`');
    }
};
