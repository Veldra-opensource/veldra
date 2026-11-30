<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Réglages des mini-jeux.
 *
 * Les jeux coûtent des points bonus et peuvent en rapporter : l'administrateur
 * fixe les tarifs. Le RTP (retour théorique) est légèrement inférieur à 100 %
 * pour que les jeux consomment des points sur la durée — ils ne sont pas une
 * ferme à points, mais un divertissement qui se paie.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Réglages des mini-jeux (activation, coûts par jeu)';
    }

    public function up(Connection $connection): void
    {
        $settings = [
            ['games.enabled', '1', 'boolean', 'games', 1, 'Mini-jeux accessibles aux membres'],
            ['games.coinflip_cost', '10', 'integer', 'games', 1, 'Coût d\'une partie de pile ou face'],
            ['games.dice_cost', '20', 'integer', 'games', 1, 'Coût d\'un lancer de dés'],
            ['games.roulette_cost', '25', 'integer', 'games', 1, 'Coût d\'un tour de roulette'],
            ['games.slots_cost', '15', 'integer', 'games', 1, 'Coût d\'un tour de machine à sous'],
        ];

        foreach ($settings as [$key, $value, $type, $group, $public, $description]) {
            $connection->execute(
                'INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`, `description`)
                 VALUES (:key, :value, :type, :group, :public, :description)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
                [
                    'key' => $key,
                    'value' => $value,
                    'type' => $type,
                    'group' => $group,
                    'public' => $public,
                    'description' => $description,
                ],
            );
        }
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            "DELETE FROM `settings` WHERE `key` IN (
                'games.enabled', 'games.coinflip_cost', 'games.dice_cost',
                'games.roulette_cost', 'games.slots_cost'
            )",
        );
    }
};