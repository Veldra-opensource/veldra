<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Suppression de compte à la demande du membre.
 *
 * La suppression détruit réellement la ligne : `deleted_at` ne sert donc pas à
 * marquer un compte parti. Il marque le compte anonyme unique auquel sont
 * réattribués les torrents des membres supprimés — seule chose qui leur
 * survit, parce que la retirer couperait le partage en cours pour tous ceux
 * qui téléchargent. Un compte ainsi marqué est exclu des listes, des
 * recherches et de toute connexion.
 *
 * À ne pas confondre avec les restrictions d'ANTI_ABUSE.md, qui sont des
 * sanctions réversibles décidées par le staff. Ici, c'est le membre qui part,
 * et c'est définitif.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Suppression de compte';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `users`
             ADD COLUMN `deleted_at` DATETIME NULL AFTER `updated_at`,
             ADD KEY `idx_users_deleted` (`deleted_at`)'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `users` DROP KEY `idx_users_deleted`, DROP COLUMN `deleted_at`'
        );
    }
};
