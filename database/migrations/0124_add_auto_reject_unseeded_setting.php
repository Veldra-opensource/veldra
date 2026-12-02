<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Délai avant refus automatique d'une publication jamais mise en seed.
 *
 * Réglable dans l'administration ; 0 désactive le refus automatique.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Refus automatique des publications sans seed (délai en heures)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`, `description`)
             VALUES (:key, :value, :type, :group, :public, :description)
             ON DUPLICATE KEY UPDATE `description` = VALUES(`description`)',
            [
                'key' => 'torrent.auto_reject_unseeded_hours',
                'value' => '48',
                'type' => 'integer',
                'group' => 'torrent',
                'public' => 0,
                'description' => 'Refus automatique d’une publication en attente sans seed de l’auteur après ce délai, en heures (0 = désactivé)',
            ],
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute("DELETE FROM `settings` WHERE `key` = 'torrent.auto_reject_unseeded_hours'");
    }
};
