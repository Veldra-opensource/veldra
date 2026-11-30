<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Sanctions automatiques des Hit & Run expirés.
 *
 * À l'expiration, la tâche cron applique une sanction progressive selon le
 * nombre d'infractions du membre (ANTI_ABUSE.md, section H&R) :
 *   1re → rappel, 2e → avertissement, 3e → avertissement sévère,
 *   à partir de `site.hr.sanctions.restriction_from` → restriction du compte.
 *
 * `sanction_level` porte le niveau appliqué sur la ligne (0 = aucune, 1-3 =
 * avertissements croissants, 4 = restriction) et `sanctioned_at` la date
 * d'application. La levée (waive) par le staff reste possible : elle sort la
 * ligne du passif des infractions, mais la sanction déjà appliquée reste
 * tracée.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Sanctions automatiques des Hit & Run expirés';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `hit_and_runs`
             ADD COLUMN `sanction_level` TINYINT UNSIGNED NOT NULL DEFAULT 0
                 AFTER `status`,
             ADD COLUMN `sanctioned_at` DATETIME NULL
                 AFTER `sanction_level`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `hit_and_runs`
             DROP COLUMN `sanctioned_at`,
             DROP COLUMN `sanction_level`'
        );
    }
};
