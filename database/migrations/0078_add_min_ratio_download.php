<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Ratio minimum pour télécharger.
 *
 * Un membre dont le ratio descend sous ce seuil ne peut plus télécharger tant
 * qu'il n'a pas remonté suffisamment de seed. Les nouveaux comptes (aucun
 * téléchargement) ne sont pas concernés : leur ratio est null, pas nul.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Ratio minimum pour télécharger (0.5 par défaut)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`, `description`)
             VALUES (:key, :value, :type, :group, :public, :description)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
            [
                'key' => 'user.min_ratio_download',
                'value' => '0.5',
                'type' => 'string',
                'group' => 'user',
                'public' => 1,
                'description' => 'Ratio minimum pour télécharger (null = pas de seuil)',
            ],
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            "DELETE FROM `settings` WHERE `key` = 'user.min_ratio_download'",
        );
    }
};