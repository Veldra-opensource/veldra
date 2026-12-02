<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Portées des jetons d'API.
 *
 * Un jeton servait jusqu'ici à tout ce que son titulaire pouvait faire, y
 * compris publier. Publier engage le compte bien plus que lire le catalogue :
 * cette capacité devient une portée, `upload`, choisie à la création du jeton.
 *
 * Les jetons existants reçoivent une liste vide. Ils gardent la lecture mais
 * perdent la publication : leur titulaire ne l'a jamais accordée en
 * connaissance de cause.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Portées des jetons d’API (publication)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            "ALTER TABLE `api_tokens` ADD COLUMN `scopes` VARCHAR(100) NOT NULL DEFAULT '' AFTER `prefix`"
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `api_tokens` DROP COLUMN `scopes`');
    }
};
