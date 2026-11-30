<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Marque les rôles dont les permissions ont été réglées à la main.
 *
 * Deux besoins s'opposaient, et il fallait trancher :
 *
 * - le seeder décrit la matrice de référence, versionnée et relue ; il la
 *   synchronise, retraits compris — sans quoi supprimer un droit dans le code
 *   ne changeait rien en base, ce qui a déjà coûté une permission fantôme ;
 * - l'administration doit pouvoir ajuster un rôle sans qu'un `--seed` efface
 *   la décision au passage.
 *
 * Ce drapeau réconcilie les deux : un rôle touché depuis l'écran devient sien,
 * et le seeder ne le retouche plus. Les autres continuent de suivre le code,
 * y compris pour les permissions nouvellement déclarées.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Rôles dont les permissions sont réglées à la main';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `roles`
                ADD COLUMN `permissions_customised` TINYINT(1) NOT NULL DEFAULT 0
                AFTER `is_staff`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `roles` DROP COLUMN `permissions_customised`');
    }
};
