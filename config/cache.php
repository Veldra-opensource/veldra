<?php

declare(strict_types=1);

use AtlasTorrent\Core\Env;

/**
 * Cache applicatif : pilote retenu, préfixe des clés et durées de vie par
 * famille de données. Le pilote fichier écrit sous `storage/cache`.
 */
return [
    'driver' => Env::get('CACHE_DRIVER', 'file'),
    'prefix' => Env::get('CACHE_PREFIX', 'atlas'),

    // Durées de vie par défaut, en secondes.
    'ttl' => [
        'settings' => 3600,
        'permissions' => 600,
        'statistics' => 300,
    ],
];
