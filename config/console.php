<?php

declare(strict_types=1);

use AtlasTorrent\Core\Env;

/**
 * Console du propriétaire : terminal et MySQL depuis l'administration.
 *
 * Éteinte par défaut. Elle ne s'allume que si le .env du serveur le demande,
 * ce qui permet de la garder en préproduction et de la couper en production
 * sans toucher au code.
 */
return [
    'enabled' => Env::get('OWNER_CONSOLE_ENABLED', false) === true,

    // Durée maximale d'une commande ou d'une requête, en secondes.
    'timeout' => max(1, min(120, (int) Env::get('OWNER_CONSOLE_TIMEOUT', 20))),

    // Cibles SSH, au format « nom=utilisateur@hôte:port », séparées par des
    // virgules. Exemple : tracker=deploy@tracker.internal:2222
    'ssh_targets' => (string) Env::get('OWNER_CONSOLE_SSH_TARGETS', ''),
    'ssh_key' => (string) Env::get('OWNER_CONSOLE_SSH_KEY', ''),
    'ssh_known_hosts' => (string) Env::get('OWNER_CONSOLE_SSH_KNOWN_HOSTS', ''),

    // Compte MySQL de la console. Par défaut celui des migrations : la console
    // sert justement aux interventions que le compte applicatif ne peut pas faire.
    'database' => [
        'host' => Env::get('OWNER_CONSOLE_DB_HOST', Env::get('DB_HOST', '127.0.0.1')),
        'port' => (int) Env::get('OWNER_CONSOLE_DB_PORT', Env::get('DB_PORT', 3306)),
        'database' => Env::get('OWNER_CONSOLE_DB_DATABASE', Env::get('DB_DATABASE', 'atlas_web')),
        'username' => Env::get('OWNER_CONSOLE_DB_USERNAME', Env::get('DB_MIGRATION_USERNAME', '')),
        'password' => Env::get('OWNER_CONSOLE_DB_PASSWORD', Env::get('DB_MIGRATION_PASSWORD', '')),
        'charset' => Env::get('DB_CHARSET', 'utf8mb4'),
        'timeout' => 10,
        'ssl_ca' => Env::get('DB_SSL_CA', ''),
        'ssl_verify' => (bool) Env::get('DB_SSL_VERIFY', true),
    ],
];
