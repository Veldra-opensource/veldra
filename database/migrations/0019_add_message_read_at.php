<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Horodatage de dernière lecture des conversations.
 *
 * `last_read_at` complète `last_read_message_id` : il permet d'afficher à
 * l'expéditeur l'heure à laquelle son correspondant a lu ses messages
 * (« Vu à HH:MM »). Il est posé à chaque lecture du fil, en même temps que le
 * pointeur d'identifiant. Une seule table par migration : MySQL valide le DDL
 * implicitement, donc rien ici ne serait annulé par un rollback.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Horodatage de lecture des conversations';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `conversation_members`
             ADD COLUMN `last_read_at` DATETIME NULL AFTER `last_read_message_id`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `conversation_members` DROP COLUMN `last_read_at`'
        );
    }
};
