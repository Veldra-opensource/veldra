<?php

declare(strict_types=1);

use AtlasTorrent\Core\Env;

/**
 * Sessions : nom du cookie, durée, portée et drapeaux de sécurité. `secure`
 * et `samesite` sont ce qui empêche le cookie de fuiter hors du site.
 */
return [
    'name' => Env::get('SESSION_NAME', 'atlas_session'),

    // Expiration après inactivité, en secondes.
    'lifetime' => (int) Env::get('SESSION_LIFETIME', 7200),

    // Cookie transmis en HTTPS uniquement. À laisser à true hors dev local.
    'secure' => (bool) Env::get('SESSION_SECURE', true),
    'samesite' => Env::get('SESSION_SAMESITE', 'Strict'),
    'path' => '/',
    'domain' => '',
];
