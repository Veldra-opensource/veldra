<?php

declare(strict_types=1);

use AtlasTorrent\Core\Env;

/**
 * Liaison avec Veldra Tracker : URL et clé de l'API interne, URLs d'annonce
 * injectées dans les .torrent. Aucun accès croisé aux bases.
 */
return [
    // Le web ne parle au tracker que par cette API interne, authentifiée
    // serveur à serveur (TRACKER_ENGINE.md). Aucun accès croisé aux bases.
    'api' => [
        'url' => Env::get('TRACKER_API_URL', ''),
        'key' => Env::get('TRACKER_API_KEY', ''),
        'timeout' => 3,
    ],

    // URLs d'announce injectées dans les fichiers .torrent générés.
    // Plusieurs entrées permettent le failover côté client.
    'announce_urls' => array_values(array_filter(
        array_map(trim(...), explode(',', (string) Env::get('TRACKER_ANNOUNCE_URLS', '')))
    )),

    'passkey' => [
        'bytes' => 32,
    ],
];
