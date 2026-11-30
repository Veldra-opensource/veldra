<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Édition des messages et messages de service.
 *
 * `edited_at` remplace la suppression : un message envoyé ne disparaît plus,
 * il se corrige. Une conversation garde ainsi un fil cohérent, et personne ne
 * peut effacer ce qu'il a écrit après coup — l'interface signale simplement
 * qu'un message a été modifié.
 *
 * `kind` distingue les messages écrits par un membre des messages de service
 * (« X a ajouté Y au groupe »), affichés différemment et non modifiables.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Édition des messages et messages de service';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `messages`
             ADD COLUMN `edited_at` DATETIME NULL AFTER `content`,
             ADD COLUMN `kind` ENUM("user", "system") NOT NULL DEFAULT "user" AFTER `edited_at`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `messages` DROP COLUMN `kind`, DROP COLUMN `edited_at`'
        );
    }
};
