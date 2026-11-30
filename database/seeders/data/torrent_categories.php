<?php

declare(strict_types=1);

/**
 * Catégories de torrents.
 *
 * Volontairement plates : une release appartient à un seul univers, et tout ce
 * qui la décrit — qualité, source, genre, langue — relève des attributs
 * (`torrent_attributes.php`). Un arbre obligerait à hiérarchiser des dimensions
 * qui ne le sont pas, et à choisir laquelle sert de branche.
 *
 * `upload_permission` réserve la publication d'une catégorie à qui détient la
 * permission nommée. NULL — le cas courant — signifie « ouverte ».
 */
return static function (): array {
    return [
        ['name' => 'Films', 'slug' => 'films', 'position' => 10],
        ['name' => 'Séries', 'slug' => 'series', 'position' => 20],
        ['name' => 'Musique', 'slug' => 'musique', 'position' => 30],
        ['name' => 'Jeux vidéo', 'slug' => 'jeux-video', 'position' => 40],
        ['name' => 'Logiciels', 'slug' => 'logiciels', 'position' => 50],
        ['name' => 'Livres & BD', 'slug' => 'livres-bd', 'position' => 60],
        // Réservée aux adultes : masquée par la préférence du compte.
        ['name' => 'XXX', 'slug' => 'xxx', 'position' => 70, 'is_adult' => 1],
        ['name' => 'Autres', 'slug' => 'autres', 'position' => 100],

        // Le client officiel du site : visible de tous, publiable par le staff
        // seul — une release qui se présente comme le logiciel d'Veldra
        // engage la confiance de qui l'installe.
        [
            'name' => 'Client Veldra',
            'slug' => 'client-atlastorrent',
            'position' => 900,
            'upload_permission' => 'admin.access',
        ],
    ];
};
