<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Ajoute le drapeau preview et le réglage site.preview_user';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `users` ADD COLUMN `is_preview` TINYINT(1) NOT NULL DEFAULT 0 AFTER `restriction_level`'
        );

        $connection->execute(
            "INSERT IGNORE INTO `settings` (`key`, `value`, `type`, `group`, `description`, `is_public`)
             VALUES ('site.preview_user', '0', 'boolean', 'inscription',
                     'Utilisateur de prévisualisation (compte de démonstration en lecture seule)', 0)"
        );

        // La création du compte « Test » vit dans 0012_preview_user_seeder :
        // users.primary_role_id porte une clé étrangère vers roles, et roles
        // n'est rempli que par 0001_roles_seeder — un INSERT ici échouerait
        // sur toute base neuve (les migrations précèdent les seeders).
    }

    public function down(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `users` DROP COLUMN `is_preview`');
        $connection->execute("DELETE FROM `settings` WHERE `key` = 'site.preview_user'");
    }
};
