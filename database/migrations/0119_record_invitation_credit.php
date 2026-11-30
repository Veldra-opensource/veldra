<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Historique du crédit débité par invitation';
    }

    public function up(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `invitations` ADD COLUMN `uses_credit` TINYINT(1) NOT NULL DEFAULT 1');
    }

    public function down(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `invitations` DROP COLUMN `uses_credit`');
    }
};
