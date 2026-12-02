<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Bonus de chance des mini-jeux joués depuis l'application mobile.
 *
 * Réglage public : la règle (MobileGameBonus) et sa valeur sont connues de
 * tous, rien n'est caché aux membres.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Bonus mobile des mini-jeux (seconde chance)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`, `description`)
             VALUES (:key, :value, :type, :group, :public, :description)
             ON DUPLICATE KEY UPDATE `description` = VALUES(`description`)',
            [
                'key' => 'games.mobile_second_chance_percent',
                'value' => '10',
                'type' => 'integer',
                'group' => 'games',
                'public' => 1,
                'description' => 'Bonus mobile : chance (en %, 0 à 50) qu’une partie perdue depuis l’application soit rejouée une fois',
            ],
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute("DELETE FROM `settings` WHERE `key` = 'games.mobile_second_chance_percent'");
    }
};
