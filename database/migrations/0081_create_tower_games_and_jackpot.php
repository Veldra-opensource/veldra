<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Table des parties de Tower interactives + pot progressif du Jackpot.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table tower_games + setting jackpot_pot';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `tower_games` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `level` TINYINT UNSIGNED NOT NULL,
                `tiles` TINYINT UNSIGNED NOT NULL,
                `traps` TINYINT UNSIGNED NOT NULL,
                `floor_traps` JSON NOT NULL,
                `current_floor` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `multiplier` DECIMAL(10,2) NOT NULL DEFAULT 1.00,
                `cost` INT UNSIGNED NOT NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT \'active\',
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_tower_user` (`user_id`),
                KEY `idx_tower_status` (`status`),
                CONSTRAINT `fk_tower_user` FOREIGN KEY (`user_id`)
                    REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );

        // Setting pour le pot progressif du Jackpot
        $connection->execute(
            'INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`, `description`)
             VALUES (:key, :value, :type, :group, :public, :description)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
            [
                'key' => 'games.jackpot_pot',
                'value' => '0',
                'type' => 'string',
                'group' => 'games',
                'public' => 1,
                'description' => 'Pot progressif du Jackpot',
            ],
        );

        // Settings pour les coûts des nouveaux jeux
        $newGames = [
            'games.video_poker_cost' => '30',
            'games.baccarat_cost' => '25',
            'games.sic_bo_cost' => '20',
            'games.dragon_tiger_cost' => '15',
            'games.limbo_cost' => '10',
            'games.tower_cost' => '25',
            'games.dice_ou_cost' => '10',
            'games.rps_cost' => '10',
            'games.memory_cost' => '20',
            'games.bingo_cost' => '20',
            'games.coin_pusher_cost' => '15',
            'games.jackpot_cost' => '50',
            'games.battle_cost' => '30',
            'games.tournament_cost' => '100',
        ];

        foreach ($newGames as $key => $value) {
            $connection->execute(
                'INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`, `description`)
                 VALUES (:key, :value, \'string\', \'games\', 0, \'Coût du jeu\')
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
                ['key' => $key, 'value' => $value],
            );
        }
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `tower_games`');
        $connection->execute("DELETE FROM `settings` WHERE `key` = 'games.jackpot_pot'");
    }
};