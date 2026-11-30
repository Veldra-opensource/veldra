<?php

declare(strict_types=1);

use AtlasTorrent\Core\Http\Request;

/**
 * Point d'entrée unique de l'application web.
 *
 * Seul ce dossier est exposé par le serveur HTTP : le code applicatif, la
 * configuration et le stockage restent hors racine web (SECURITY.md).
 */

// Assets versionnés (/assets/v123/js/main.js → /assets/js/main.js), servis
// avant tout démarrage de l'application : ni session ni base pour un fichier
// statique. La version change à chaque déploiement, d'où un cache immuable.
// Le motif interdit tout « .. » ou sous-dossier : pas de traversée possible.
const VERSIONED_ASSET = '#^/assets/v\d+/(css|js)/([a-z0-9-]+)\.(css|js)$#';

$assetPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

if (preg_match(VERSIONED_ASSET, $assetPath, $asset) === 1 && $asset[1] === $asset[3]) {
    $file = __DIR__ . '/assets/' . $asset[1] . '/' . $asset[2] . '.' . $asset[3];

    if (is_file($file)) {
        header('Content-Type: ' . ($asset[3] === 'js' ? 'text/javascript' : 'text/css') . '; charset=utf-8');
        header('Cache-Control: public, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        readfile($file);

        return;
    }

    http_response_code(404);

    return;
}

$application = require dirname(__DIR__) . '/bootstrap/app.php';

$application->handle(Request::capture())->send();
