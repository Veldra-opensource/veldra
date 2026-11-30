<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Upload acheté avec les points bonus (bonus ratio, FEATURES.md).
 *
 * Le tracker est l'unique source de vérité d'`uploaded` (TRACKER_ENGINE.md) :
 * la synchronisation l'écrase à chaque passe. Un crédit acheté ne doit pas
 * disparaître à la prochaine synchronisation, il vit donc dans un compteur
 * séparé qui s'ajoute à l'upload réel pour le calcul du ratio.
 *
 * C'est un agrégat (octets cumulés), pas un historique : conforme à la
 * politique Zero Log (SECURITY.md).
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Upload crédité via les points bonus';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `users`
             ADD COLUMN `credited_upload` BIGINT UNSIGNED NOT NULL DEFAULT 0
             AFTER `uploaded`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `users` DROP COLUMN `credited_upload`');
    }
};
