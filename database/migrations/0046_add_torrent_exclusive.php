<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Exclusivités du site.
 *
 * `is_exclusive` marque une release qu'on ne trouve nulle part ailleurs :
 * encodée, montée ou produite ici. C'est ce qui justifie un tracker privé, et
 * c'est le seul contenu que la fermeture d'Veldra ferait disparaître —
 * il mérite donc d'être distingué du reste du catalogue.
 *
 * Le drapeau est déclaratif : rien ne peut le vérifier automatiquement, c'est
 * l'uploader qui l'affirme et le staff qui tranche en cas d'abus.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Exclusivités du site';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
             ADD COLUMN `is_exclusive` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_freeleech`,
             ADD KEY `idx_torrents_exclusive` (`is_exclusive`, `created_at`)'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
             DROP KEY `idx_torrents_exclusive`,
             DROP COLUMN `is_exclusive`'
        );
    }
};
