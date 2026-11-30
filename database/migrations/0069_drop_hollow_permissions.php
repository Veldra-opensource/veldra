<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Retire deux permissions que rien ne vérifiait.
 *
 * `admin.events` et `user.edit_any` étaient déclarées, accordées à des rôles et
 * affichées dans la matrice, mais aucune ligne du site ne les consultait :
 * cochées ou non, elles n'ouvraient rien.
 *
 * Une matrice de permissions ne vaut que si chaque case correspond à un droit
 * réel — une seule case décorative suffit à faire douter de toutes les autres.
 * Les événements communautaires ne sont pas au programme (FEATURES.md) et la
 * modification du profil d'autrui n'existe nulle part : ces deux lignes
 * partent, quitte à les réintroduire le jour où le code les honorera.
 *
 * Les attributions suivent par cascade sur `role_permissions`.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Suppression des permissions sans effet (admin.events, user.edit_any)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'DELETE FROM `permissions` WHERE `name` IN (:evenements, :profil)',
            ['evenements' => 'admin.events', 'profil' => 'user.edit_any'],
        );
    }

    public function down(Connection $connection): void
    {
        // Le seeder des permissions les recréerait s'il les déclarait encore ;
        // il ne les déclare plus, donc il n'y a rien à rétablir ici.
    }
};
