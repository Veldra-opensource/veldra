<?php

declare(strict_types=1);

use AtlasTorrent\Controllers\Api\TorznabController;
use AtlasTorrent\Controllers\Api\TorrentSubmissionController;
use AtlasTorrent\Controllers\Api\V1Controller;
use AtlasTorrent\Core\Routing\Router;
use AtlasTorrent\Controllers\Api\Mobile\MobileAuthController;
use AtlasTorrent\Controllers\Api\Mobile\MobileChatController;
use AtlasTorrent\Middleware\AuthenticateApiToken;
use AtlasTorrent\Middleware\AuthenticateMobileSession;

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

// Application mobile (docs/API_MOBILE.md). La connexion est le seul point
// d'entrée sans jeton : elle exige les trois facteurs, sous les mêmes limites
// que le formulaire du site. Tout le reste exige une session mobile, dont la
// portée `mobile` n'est jamais accordée à un jeton personnel.
$router->post('/api/mobile/v1/connexion', [MobileAuthController::class, 'login'])->setName('api.mobile.login');

$router->group(
    ['prefix' => '/api/mobile/v1', 'middleware' => [AuthenticateMobileSession::class]],
    static function (Router $router): void {
        $router->get('/moi', [MobileAuthController::class, 'me'])->setName('api.mobile.me');
        $router->post('/deconnexion', [MobileAuthController::class, 'logout'])->setName('api.mobile.logout');
        $router->get('/sessions', [MobileAuthController::class, 'sessions'])->setName('api.mobile.sessions');
        $router->post('/sessions/{id:\d+}/revoquer', [MobileAuthController::class, 'revoke'])
            ->setName('api.mobile.sessions.revoke');

        $router->get('/chat/salons', [MobileChatController::class, 'channels'])->setName('api.mobile.chat.channels');
        $router->get('/chat/{channel:[a-z0-9-]+}/messages', [MobileChatController::class, 'messages'])
            ->setName('api.mobile.chat.messages');
        $router->post('/chat/{channel:[a-z0-9-]+}', [MobileChatController::class, 'send'])->setName('api.mobile.chat.send');
        $router->post('/chat/messages/{id:\d+}/reaction', [MobileChatController::class, 'react'])
            ->setName('api.mobile.chat.react');
        $router->post('/chat/messages/{id:\d+}/supprimer', [MobileChatController::class, 'destroy'])
            ->setName('api.mobile.chat.delete');
        $router->post('/chat/messages/{id:\d+}/signaler', [MobileChatController::class, 'report'])
            ->setName('api.mobile.chat.report');
        $router->post('/chat/membres/{userId:\d+}/silence', [MobileChatController::class, 'mute'])
            ->setName('api.mobile.chat.mute');
    },
);
