<?php

declare(strict_types=1);

use AtlasTorrent\Core\Env;

/**
 * Identité et environnement de l'application : nom du site, URL publique,
 * fuseau, langue et clé applicative. La clé vient de `.env`, jamais du dépôt.
 */
return [
    'name' => Env::get('APP_NAME', 'Veldra'),
    'env' => Env::get('APP_ENV', 'production'),
    'debug' => (bool) Env::get('APP_DEBUG', false),
    'api_torrent_submission' => Env::get('API_TORRENT_SUBMISSION', false) === true,
    // Publications acceptées par minute et par compte via l'API (doublons et
    // refus compris : chaque tentative coûte une lecture et une validation).
    'api_upload_per_minute' => max(1, (int) Env::get('API_UPLOAD_PER_MINUTE', 10)),
    'url' => Env::get('APP_URL', 'http://localhost:8000'),
    'timezone' => Env::get('APP_TIMEZONE', 'Europe/Paris'),
    'locale' => Env::get('APP_LOCALE', 'fr'),

    // Clé de chiffrement des données sensibles (AES-256, SECURITY.md).
    // Générer avec : php -r "echo base64_encode(random_bytes(32));"
    'key' => Env::get('APP_KEY'),
];
