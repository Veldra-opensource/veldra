<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Identification d'une demande de contenu : année de sortie et lien de
 * référence (IMDB, TMDB, AlloCiné…) pour lever toute ambiguïté entre des
 * œuvres homonymes.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Année et lien de référence des demandes de contenu';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `content_requests`
             ADD COLUMN `year` SMALLINT UNSIGNED DEFAULT NULL AFTER `title`,
             ADD COLUMN `reference_url` VARCHAR(500) DEFAULT NULL AFTER `year`'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `content_requests`
             DROP COLUMN `year`,
             DROP COLUMN `reference_url`'
        );
    }
};
