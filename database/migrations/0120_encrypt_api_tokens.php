<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Stockage chiffré facultatif des jetons API';
    }

    public function up(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `api_tokens` ADD COLUMN `token_ciphertext` VARCHAR(255) NULL');
    }

    public function down(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `api_tokens` DROP COLUMN `token_ciphertext`');
    }
};
