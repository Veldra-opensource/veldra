<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Statut « annulé » pour les obligations Hit & Run.
 *
 * Un torrent retiré du catalogue (soft delete, `status = 'removed'`) ne peut
 * plus être annoncé par le tracker : le membre ne peut plus tenir son
 * obligation de seed. La laisser expirer ferait un faux positif — une dette
 * impossible à remplir. L'annulation (cancelled) se distingue de la levée
 * (waived) : ce n'est pas une clémence du staff, c'est l'obligation qui
 * devient sans objet.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Statut annulé (cancelled) pour les obligations Hit & Run';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `hit_and_runs`
             MODIFY `status`
                 ENUM(\'pending\', \'cleared\', \'expired\', \'waived\', \'cancelled\')
                 NOT NULL DEFAULT \'pending\''
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `hit_and_runs`
             MODIFY `status`
                 ENUM(\'pending\', \'cleared\', \'expired\', \'waived\')
                 NOT NULL DEFAULT \'pending\''
        );
    }
};
