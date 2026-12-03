<?php

declare(strict_types=1);

/**
 * Attributs de classement des torrents, par catégorie.
 *
 * Un torrent appartient à **une** catégorie (Films, Séries…) et porte autant
 * d'attributs que nécessaire. C'est ce qui distingue ce modèle d'un arbre de
 * sous-catégories : « 1080p », « BluRay » et « VOSTFR » décrivent la même
 * release sans se contredire, alors qu'un arbre obligerait à choisir laquelle
 * de ces trois dimensions sert de branche.
 *
 * Chaque groupe déclare :
 *   - `slug`     identifiant stable, utilisé dans les URL de filtrage ;
 *   - `name`     libellé affiché ;
 *   - `multiple` true si plusieurs valeurs peuvent être cochées ;
 *   - `required` true si le groupe doit être renseigné à la publication ;
 *   - `values`   les valeurs proposées, dans l'ordre d'affichage.
 *
 * Ajouter une valeur ne demande qu'une ligne ici : ni migration, ni code.
 */

// --- Blocs partagés ----------------------------------------------------------
// Vidéo et audio se décrivent de la même manière pour un film et pour une
// série : les décrire deux fois inviterait les deux copies à diverger.

$resolutions = [
    'name' => 'Résolution',
    'required' => true,
    'values' => [
        '4K / 2160p', '1440p', '1080p', '1080i', '720p', '576p', '480p', 'SD', 'Variable',
    ],
];

$sourceVideo = [
    'name' => 'Source',
    'required' => true,
    'values' => [
        'UHD BluRay', 'BluRay Remux', 'BluRay', 'BDRip', 'WEB-DL', 'WEBRip',
        // Pour une release « WEB » dont le nom ne dit pas DL ou Rip : choisir
        // l'un des deux au hasard fausserait le classement.
        'WEB (non précisé)', 'HDTV', 'DVD', 'DVDRip', 'HDRip', 'SCR', 'TS / CAM',
    ],
];

$codecVideo = [
    'name' => 'Codec vidéo',
    'values' => ['x265 / HEVC', 'x264 / H.264', 'AV1', 'VP9', 'XviD', 'MPEG-2', 'VC-1'],
];

$codecAudio = [
    'name' => 'Codec audio',
    'multiple' => true,
    'values' => [
        'Dolby TrueHD Atmos', 'DTS-HD MA', 'DTS-X', 'DTS', 'E-AC3 / DD+', 'AC3 / DD',
        'FLAC', 'AAC', 'Opus', 'MP3',
    ],
];

$dynamique = [
    'name' => 'Plage dynamique',
    'multiple' => true,
    'values' => ['SDR', 'HDR10', 'HDR10+', 'Dolby Vision', 'HLG'],
];

$langueAudio = [
    'name' => 'Langue audio',
    'multiple' => true,
    'required' => true,
    'values' => [
        'VFF (France)', 'VFQ (Québec)', 'VFI', 'VO', 'VOSTFR', 'MULTi', 'Muet',
    ],
];

$sousTitres = [
    'name' => 'Sous-titres',
    'multiple' => true,
    'values' => ['Français', 'Anglais', 'Forcés', 'SDH / malentendants', 'Autres langues', 'Aucun'],
];

return static function () use (
    $resolutions,
    $sourceVideo,
    $codecVideo,
    $codecAudio,
    $dynamique,
    $langueAudio,
    $sousTitres,
): array {
    return [
        // --- Films ---------------------------------------------------------------
        'films' => [
            'resolution' => $resolutions,
            'source' => $sourceVideo,
            'codec-video' => $codecVideo,
            'codec-audio' => $codecAudio,
            'dynamique' => $dynamique,
            'langue-audio' => $langueAudio,
            'sous-titres' => $sousTitres,
            'genre' => [
                'name' => 'Genre',
                'multiple' => true,
                'values' => [
                    'Action', 'Animation', 'Aventure', 'Biopic', 'Comédie', 'Documentaire',
                    'Drame', 'Épouvante / Horreur', 'Fantastique', 'Guerre', 'Historique',
                    'Musical', 'Policier', 'Romance', 'Science-fiction', 'Thriller', 'Western',
                    'XXX',
                ],
            ],
            'edition' => [
                'name' => 'Édition',
                'multiple' => true,
                'values' => [
                    'Director’s Cut', 'Version longue', 'Remasterisé', 'IMAX',
                    'Non censuré', 'Coffret / Intégrale', 'Édition limitée',
                ],
            ],
            'annee' => [
                'name' => 'Décennie',
                'values' => [
                    '2020s', '2010s', '2000s', '1990s', '1980s', '1970s', '1960s', 'Avant 1960',
                ],
            ],
        ],

        // --- Séries --------------------------------------------------------------
        'series' => [
            'decoupage' => [
                'name' => 'Découpage',
                'required' => true,
                'values' => [
                    'Épisode', 'Saison complète', 'Plusieurs saisons', 'Série complète', 'Pack en cours',
                ],
            ],
            'statut' => [
                'name' => 'Statut de la série',
                'values' => ['En cours', 'Terminée', 'Annulée', 'Mini-série'],
            ],
            'resolution' => $resolutions,
            'source' => $sourceVideo,
            'codec-video' => $codecVideo,
            'codec-audio' => $codecAudio,
            'dynamique' => $dynamique,
            'langue-audio' => $langueAudio,
            'sous-titres' => $sousTitres,
            'genre' => [
                'name' => 'Genre',
                'multiple' => true,
                'values' => [
                    'Action', 'Animation', 'Anime', 'Comédie', 'Documentaire', 'Drame',
                    'Épouvante / Horreur', 'Fantastique', 'Historique', 'Policier',
                    'Réalité', 'Romance', 'Science-fiction', 'Téléréalité', 'Thriller',
                ],
            ],
        ],

        // --- Musique -------------------------------------------------------------
        'musique' => [
            'format' => [
                'name' => 'Format',
                'required' => true,
                'values' => ['FLAC', 'ALAC', 'WAV', 'AIFF', 'MP3', 'AAC', 'Opus', 'DSD'],
            ],
            'qualite' => [
                'name' => 'Qualité',
                'required' => true,
                'values' => [
                    'Hi-Res 24 bits', 'Lossless 16 bits', '320 kbps', 'V0 (VBR)',
                    'V2 (VBR)', '256 kbps', '192 kbps', 'Variable',
                ],
            ],
            'type-sortie' => [
                'name' => 'Type de sortie',
                'required' => true,
                'values' => [
                    'Album', 'EP', 'Single', 'Compilation', 'Live', 'Bande originale',
                    'Discographie', 'Remix', 'DJ Set',
                ],
            ],
            'source' => [
                'name' => 'Source',
                'values' => ['CD', 'Vinyle', 'WEB', 'SACD', 'DVD-Audio', 'Cassette', 'Radio'],
            ],
            'genre' => [
                'name' => 'Genre',
                'multiple' => true,
                'values' => [
                    'Blues', 'Chanson française', 'Classique', 'Country', 'Électronique',
                    'Folk', 'Funk / Soul', 'Hip-hop', 'Jazz', 'Metal', 'Pop', 'Punk',
                    'Rap français', 'Reggae', 'R&B', 'Rock', 'World',
                ],
            ],
        ],

        // --- Jeux vidéo ----------------------------------------------------------
        'jeux-video' => [
            'plateforme' => [
                'name' => 'Plateforme',
                'required' => true,
                'values' => [
                    'PC Windows', 'PC Linux', 'macOS', 'PlayStation 5', 'PlayStation 4',
                    'PlayStation 3', 'PlayStation 2', 'PlayStation', 'PSP', 'PS Vita',
                    'Xbox Series', 'Xbox One', 'Xbox 360', 'Xbox', 'Nintendo Switch',
                    'Nintendo 3DS', 'Nintendo DS', 'Wii U', 'Wii', 'GameCube', 'Nintendo 64',
                    'Super Nintendo', 'NES', 'Mega Drive', 'Android', 'Arcade',
                ],
            ],
            'contenu' => [
                'name' => 'Contenu',
                'required' => true,
                'values' => [
                    'Jeu complet', 'Repack', 'DLC / Extension', 'Mise à jour', 'ROM',
                    'Mod', 'Démo', 'Bêta',
                ],
            ],
            'genre' => [
                'name' => 'Genre',
                'multiple' => true,
                'values' => [
                    'Action', 'Aventure', 'Combat', 'Course', 'FPS', 'Gestion', 'Horreur',
                    'Indépendant', 'MMO', 'Plateforme', 'Puzzle', 'Rétro', 'RPG',
                    'Simulation', 'Sport', 'Stratégie', 'Survie', 'TPS',
                ],
            ],
            'langue' => [
                'name' => 'Langue',
                'multiple' => true,
                'values' => ['Français', 'Anglais', 'Multilingue', 'Sous-titres français', 'Japonais'],
            ],
        ],

        // --- Logiciels -----------------------------------------------------------
        'logiciels' => [
            'systeme' => [
                'name' => 'Système',
                'required' => true,
                'values' => ['Windows', 'macOS', 'Linux', 'Android', 'iOS', 'Multiplateforme'],
            ],
            'architecture' => [
                'name' => 'Architecture',
                'values' => ['x64', 'x86 (32 bits)', 'ARM64', 'Universel'],
            ],
            'usage' => [
                'name' => 'Usage',
                'multiple' => true,
                'required' => true,
                'values' => [
                    'Bureautique', 'Graphisme', 'Audio', 'Vidéo', 'Développement',
                    'Sécurité', 'Système / Utilitaires', 'Réseau', 'CAO / 3D',
                    'Éducation', 'Émulation', 'Serveur',
                ],
            ],
            'licence' => [
                'name' => 'Licence',
                'values' => ['Libre / open source', 'Gratuiciel', 'Version complète', 'Version d’essai'],
            ],
            'conditionnement' => [
                'name' => 'Conditionnement',
                'values' => ['Installateur', 'Portable', 'Image disque', 'Machine virtuelle', 'Paquet'],
            ],
            'langue' => [
                'name' => 'Langue',
                'multiple' => true,
                'values' => ['Français', 'Anglais', 'Multilingue'],
            ],
        ],

        // --- Livres & BD ---------------------------------------------------------
        'livres-bd' => [
            'format' => [
                'name' => 'Format',
                'required' => true,
                'values' => ['EPUB', 'PDF', 'CBZ / CBR', 'MOBI / AZW3', 'DJVU', 'MP3 / M4B (audio)'],
            ],
            'type' => [
                'name' => 'Type',
                'required' => true,
                'values' => [
                    'Roman', 'Essai', 'Bande dessinée', 'Manga', 'Comics', 'Manuel',
                    'Magazine', 'Livre audio', 'Jeunesse', 'Beau livre',
                ],
            ],
            'genre' => [
                'name' => 'Genre',
                'multiple' => true,
                'values' => [
                    'Aventure', 'Biographie', 'Fantasy', 'Histoire', 'Horreur', 'Humour',
                    'Informatique', 'Policier', 'Romance', 'Science-fiction', 'Sciences',
                    'Thriller', 'Cuisine', 'Développement personnel',
                ],
            ],
            'langue' => [
                'name' => 'Langue',
                'multiple' => true,
                'required' => true,
                'values' => ['Français', 'Anglais', 'Multilingue', 'Autre'],
            ],
            'qualite' => [
                'name' => 'Qualité du scan',
                'values' => ['Numérique natif', 'Scan haute qualité', 'Scan standard', 'OCR'],
            ],
        ],

        // --- Client Veldra -------------------------------------------------
        'client-atlastorrent' => [
            'systeme' => [
                'name' => 'Système',
                'required' => true,
                'values' => ['Windows', 'macOS', 'Linux', 'Android', 'Multiplateforme'],
            ],
            'canal' => [
                'name' => 'Canal',
                'required' => true,
                'values' => ['Stable', 'Bêta', 'Nightly'],
            ],
        ],
    ];
};
