<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Points bonus attachés à chaque badge.
 *
 * Un badge ne rapportait rien : il s'affichait sur le profil et s'arrêtait là.
 * C'est assez pour qui collectionne, pas pour qui hésite à s'y mettre. La
 * récompense est portée par le badge lui-même plutôt que par une constante :
 * décrocher « dix ans d'ancienneté » ne vaut pas « premier message posté », et
 * le montant doit pouvoir se régler badge par badge, depuis la base, sans
 * redéploiement.
 *
 * Zéro reste possible : un badge purement honorifique n'a pas à payer.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Points bonus accordés à l’obtention d’un badge';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `badges`
                ADD COLUMN `reward_points` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `threshold`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `badges` DROP COLUMN `reward_points`');
    }
};
