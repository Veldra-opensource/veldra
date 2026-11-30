<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * « Notre logiciel » devient « Client Veldra ».
 *
 * Le premier nom se lisait comme une variante de « Logiciels », la catégorie
 * voisine où les membres déposent des applications tierces : rien n'indiquait
 * qu'il s'agissait du client officiel du site. Le nouveau nom dit ce que
 * contient la catégorie — le programme d'Veldra, qui publie sur le
 * tracker via l'API — et ne peut plus être confondu avec elle.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Renommage de la catégorie du client officiel';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'UPDATE `torrent_categories`
             SET `name` = :name, `slug` = :slug
             WHERE `slug` = :ancien',
            [
                'name' => 'Client Veldra',
                'slug' => 'client-atlastorrent',
                'ancien' => 'notre-logiciel',
            ],
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'UPDATE `torrent_categories`
             SET `name` = :name, `slug` = :slug
             WHERE `slug` = :actuel',
            [
                'name' => 'Notre logiciel',
                'slug' => 'notre-logiciel',
                'actuel' => 'client-atlastorrent',
            ],
        );
    }
};
