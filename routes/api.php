<?php

declare(strict_types=1);

use AtlasTorrent\Controllers\Api\TorznabController;
use AtlasTorrent\Controllers\Api\TorrentSubmissionController;
use AtlasTorrent\Controllers\Api\V1Controller;
use AtlasTorrent\Core\Routing\Router;
use AtlasTorrent\Middleware\AuthenticateApiToken;

/**
 * Routes de l'API REST, versionnée (FEATURES.md).
 *
 * Le préfixe /api/internal est réservé à la communication serveur à serveur
 * avec Veldra Tracker : il s'authentifie par clé privée et non par session.
 *
 * @var Router $router
 */

// Authentification par jeton personnel, jamais par session : une API qui
// accepterait le cookie du navigateur serait actionnable depuis un autre site.
$router->group(
    ['prefix' => '/api/v1', 'middleware' => [AuthenticateApiToken::class]],
    static function (Router $router): void {
        $router->get('/moi', [V1Controller::class, 'me'])->setName('api.v1.me');

        $router->get('/derniers', [V1Controller::class, 'latest'])->setName('api.v1.latest');
        $router->get('/categories', [V1Controller::class, 'categories'])->setName('api.v1.categories');

        $router->get('/torrents', [V1Controller::class, 'torrents'])->setName('api.v1.torrents');
        $router->post('/torrents', [TorrentSubmissionController::class, 'store'])->setName('api.v1.torrents.store');
        $router->get('/torrents/{id:\d+}', [V1Controller::class, 'torrent'])->setName('api.v1.torrent');

        // Le `.torrent` est servi avec la clé du porteur du jeton : c'est le
        // point d'entrée dont un client a réellement besoin.
        $router->get('/torrents/{id:\d+}/fichier', [V1Controller::class, 'download'])
            ->setName('api.v1.download');

        // Torznab : le point d'entrée qu'utilisent Radarr et Sonarr. Une seule
        // URL, le paramètre `t` décrit l'action (caps, search, movie, tvsearch).
        $router->get('/torznab', [TorznabController::class, 'index'])->setName('api.v1.torznab');
        $router->get('/torznab/download', [TorznabController::class, 'download'])->setName('api.v1.torznab.download');
    },
);
