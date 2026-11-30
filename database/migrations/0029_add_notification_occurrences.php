<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Regroupement des notifications.
 *
 * Chaque message créait une notification par destinataire : dix messages dans
 * un groupe de vingt en produisaient cent quatre-vingt-dix, et la cloche
 * devenait inutilisable.
 *
 * Une notification non lue portant sur le même objet est désormais réutilisée :
 * `occurrences` compte les événements accumulés, et `created_at` est remis à
 * jour pour que l'entrée remonte en tête. Dès qu'elle est lue, la suivante
 * repart à un.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Regroupement des notifications';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `notifications`
             ADD COLUMN `occurrences` SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER `is_read`,
             ADD KEY `idx_notifications_grouping` (`user_id`, `is_read`, `subject_type`, `subject_id`)'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `notifications`
             DROP KEY `idx_notifications_grouping`,
             DROP COLUMN `occurrences`'
        );
    }
};
