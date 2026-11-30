<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Sursis d'échéance Hit & Run pour progression réelle mais incomplète.
 *
 * Le seed n'est crédité que par annonces reçues au tracker (ANTI_ABUSE.md) :
 * un membre dont la connexion est instable peut réellement laisser son
 * client ouvert sans que tout son temps de partage soit compté, et arriver à
 * l'échéance avec un seed engagé mais insuffisant. Le traiter comme un
 * abandon (sanction immédiate) serait un faux positif — le distinguer d'un
 * membre qui n'a rien seedé du tout exige de savoir si un sursis a déjà été
 * accordé, d'où cette colonne. Un seul sursis par obligation : le mécanisme
 * protège la connexion instable, pas l'abandon répété.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Sursis d\'échéance Hit & Run (une fois) pour seed engagé mais insuffisant';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `hit_and_runs`
             ADD COLUMN `grace_extended_at` DATETIME NULL AFTER `deadline_at`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `hit_and_runs` DROP COLUMN `grace_extended_at`'
        );
    }
};
