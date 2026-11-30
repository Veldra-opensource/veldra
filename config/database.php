<?php

declare(strict_types=1);

use AtlasTorrent\Core\Env;

/**
 * Connexions MySQL. Deux comptes par base — l'applicatif sans droit DDL, le
 * migrateur avec — pour qu'une injection réussie ne puisse pas toucher au schéma.
 */
return [
    'default' => 'web',

    'connections' => [
        // Base de l'application web. Le tracker possède la sienne
        // (atlas_tracker) et n'est jamais joint depuis ici (TRACKER_ENGINE.md).
        'web' => [
            'host' => Env::get('DB_HOST', '127.0.0.1'),
            'port' => (int) Env::get('DB_PORT', 3306),
            'database' => Env::get('DB_DATABASE', 'atlas_web'),
            'username' => Env::get('DB_USERNAME', 'atlas_app'),
            'password' => Env::get('DB_PASSWORD', ''),
            'charset' => Env::get('DB_CHARSET', 'utf8mb4'),
            'collation' => Env::get('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'timeout' => 5,
            'ssl_ca' => Env::get('DB_SSL_CA', ''),
            'ssl_verify' => (bool) Env::get('DB_SSL_VERIFY', true),
        ],

        // Compte réservé aux migrations. SECURITY.md limite le compte applicatif
        // à SELECT/INSERT/UPDATE/DELETE : une injection SQL réussie ne doit pas
        // pouvoir modifier le schéma ni supprimer une table. Les privilèges DDL
        // sont donc isolés ici et ne servent qu’en ligne de commande, et dans la
        // console du propriétaire si elle est allumée (config/console.php).
        'migration' => [
            'host' => Env::get('DB_HOST', '127.0.0.1'),
            'port' => (int) Env::get('DB_PORT', 3306),
            'database' => Env::get('DB_DATABASE', 'atlas_web'),
            'username' => Env::get('DB_MIGRATION_USERNAME', 'atlas_migrator'),
            'password' => Env::get('DB_MIGRATION_PASSWORD', ''),
            'charset' => Env::get('DB_CHARSET', 'utf8mb4'),
            'collation' => Env::get('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'timeout' => 10,
            'ssl_ca' => Env::get('DB_SSL_CA', ''),
            'ssl_verify' => (bool) Env::get('DB_SSL_VERIFY', true),
        ],
    ],
];
