<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Parties de Mines en cours.
 *
 * Le démineur interactif nécessite un état persistant entre les clics du
 * joueur : positions des mines, cases déjà révélées, multiplicateur courant.
 * Cette table stocke cet état. Une partie est « active » tant que le joueur
 * n'a ni touché une mine ni encaissé ses gains.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Table des parties de Mines interactives';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `mines_games` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `level` TINYINT UNSIGNED NOT NULL,
                `grid_size` TINYINT UNSIGNED NOT NULL,
                `mine_count` TINYINT UNSIGNED NOT NULL,
                `mines` JSON NOT NULL,
                `revealed` JSON NOT NULL DEFAULT (JSON_ARRAY()),
                `hit` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `multiplier` DECIMAL(10,2) NOT NULL DEFAULT 1.00,
                `cost` INT UNSIGNED NOT NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT \'active\',
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_mines_user` (`user_id`),
                KEY `idx_mines_status` (`status`),
                CONSTRAINT `fk_mines_user` FOREIGN KEY (`user_id`)
                    REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `mines_games`');
    }
};