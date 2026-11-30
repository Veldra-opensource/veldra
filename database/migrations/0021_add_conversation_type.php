<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Type de conversation : échange à deux ou groupe.
 *
 * Le type est dérivé du nombre de membres mais stocké explicitement : un groupe
 * dont il ne reste que deux membres reste un groupe, avec son nom et son
 * historique. Le déduire du décompte le ferait basculer en conversation privée
 * au premier départ, ce qui changerait son sens sans que personne ne l'ait
 * demandé.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Type de conversation (privée ou groupe)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `conversations`
             ADD COLUMN `type` ENUM("direct", "group") NOT NULL DEFAULT "direct" AFTER `subject`,
             ADD KEY `idx_conversations_type` (`type`)'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `conversations` DROP KEY `idx_conversations_type`, DROP COLUMN `type`'
        );
    }
};
