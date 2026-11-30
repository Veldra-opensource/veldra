<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Rôle d'un membre dans une conversation.
 *
 * Le rôle vit sur l'appartenance plutôt que sur la conversation : une colonne
 * `owner_id` devrait être remise à jour à chaque départ, avec le risque de
 * pointer un membre absent. Ici, transférer la propriété se résume à changer
 * une ligne, et un groupe sans propriétaire est impossible par construction.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Rôle des membres de conversation';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `conversation_members`
             ADD COLUMN `role` ENUM("owner", "member") NOT NULL DEFAULT "member" AFTER `user_id`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `conversation_members` DROP COLUMN `role`');
    }
};
