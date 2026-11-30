<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Épinglage des conversations.
 *
 * L'épinglage est propre à chaque membre, comme l'archivage : une conversation
 * importante pour l'un ne l'est pas forcément pour l'autre. La colonne vit donc
 * sur l'appartenance, pas sur la conversation.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Épinglage des conversations';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `conversation_members`
             ADD COLUMN `pinned_at` DATETIME NULL AFTER `archived_at`,
             ADD KEY `idx_members_pinned` (`user_id`, `pinned_at`)'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `conversation_members`
             DROP KEY `idx_members_pinned`,
             DROP COLUMN `pinned_at`'
        );
    }
};
