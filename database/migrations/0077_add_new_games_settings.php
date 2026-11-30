<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Réglages des 9 nouveaux mini-jeux.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Réglages des 9 nouveaux mini-jeux (coûts par jeu)';
    }

    public function up(Connection $connection): void
    {
        $settings = [
            ['games.mines_cost', '30', 'integer', 'games', 1, 'Coût d\'une partie de Mines'],
            ['games.crash_cost', '20', 'integer', 'games', 1, 'Coût d\'une partie de Crash'],
            ['games.plinko_cost', '15', 'integer', 'games', 1, 'Coût d\'une partie de Plinko'],
            ['games.scratch_cost', '20', 'integer', 'games', 1, 'Coût d\'une partie de Scratch Card'],
            ['games.blackjack_cost', '30', 'integer', 'games', 1, 'Coût d\'une partie de Blackjack'],
            ['games.wheel_cost', '25', 'integer', 'games', 1, 'Coût d\'une partie de Wheel of Fortune'],
            ['games.higher_lower_cost', '15', 'integer', 'games', 1, 'Coût d\'une partie de Higher/Lower'],
            ['games.keno_cost', '20', 'integer', 'games', 1, 'Coût d\'une partie de Keno'],
            ['games.lucky_boxes_cost', '25', 'integer', 'games', 1, 'Coût d\'une partie de Lucky Boxes'],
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
                'games.mines_cost', 'games.crash_cost', 'games.plinko_cost',
                'games.scratch_cost', 'games.blackjack_cost', 'games.wheel_cost',
                'games.higher_lower_cost', 'games.keno_cost', 'games.lucky_boxes_cost'
            )",
        );
    }
};