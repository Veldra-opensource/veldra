<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Ajoute le tarif de rachat d\'un Hit & Run en boutique';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            "INSERT IGNORE INTO `settings` (`key`, `value`, `type`, `group`, `is_public`, `description`)
             VALUES ('shop.hnr_buyback_cost', '750', 'integer', 'shop', 1,
                     'Points bonus pour racheter un Hit & Run expiré')"
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute("DELETE FROM `settings` WHERE `key` = 'shop.hnr_buyback_cost'");
    }
};
