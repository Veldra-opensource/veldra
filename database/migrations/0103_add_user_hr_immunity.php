<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Protection Hit & Run par don.
 *
 * Permet d'acheter une immunité temporaire contre les sanctions H&R via la
 * boutique de dons. L'immunité est stockée dans `hr_immunity_until` sur le
 * compte utilisateur et vérifiée avant chaque sanction.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Protection Hit & Run par don';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `users`
             ADD COLUMN `hr_immunity_until` DATETIME NULL AFTER `freeleech_until`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `users` DROP COLUMN `hr_immunity_until`'
        );
    }
};
