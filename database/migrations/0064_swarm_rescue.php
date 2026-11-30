<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Sauvetage automatique des essaims.
 *
 * Deux états qu'il faut distinguer, et que `is_freeleech` seul ne permet pas :
 *
 * `freeleech_auto` retient que le freeleech a été posé par la tâche, et non par
 * un membre du staff. Sans cette distinction, le sauvetage lèverait à la
 * première remontée d'essaim un freeleech qu'un administrateur avait posé pour
 * une tout autre raison — une sortie mise en avant, un événement.
 *
 * `swarm_alerted_at` retient qu'on a déjà prévenu ceux qui suivent le torrent.
 * Sans elle, chaque passage de la tâche renverrait la même alerte, et la seule
 * chose qu'apprendraient les membres serait à ignorer les notifications.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Freeleech automatique et alerte d\'essaim';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
                ADD COLUMN `freeleech_auto` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_freeleech`,
                ADD COLUMN `swarm_alerted_at` DATETIME NULL DEFAULT NULL AFTER `freeleech_auto`,
                ADD KEY `idx_torrents_freeleech_auto` (`freeleech_auto`)'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
                DROP KEY `idx_torrents_freeleech_auto`,
                DROP COLUMN `swarm_alerted_at`,
                DROP COLUMN `freeleech_auto`'
        );
    }
};
