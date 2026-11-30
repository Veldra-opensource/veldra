<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\PreferenceService;
use AtlasTorrent\Services\Torrent\TorrentBrowser;

/**
 * Accueil : ce qui vient d'arriver sur le site.
 *
 * Page d'arrivée après connexion. Elle montre le catalogue vivant — dernières
 * sorties et exclusivités — plutôt que l'état du compte : ce qu'on vient
 * chercher en ouvrant un tracker, c'est ce qui est nouveau. Le tableau de bord
 * reste accessible, rangé avec le compte. Les actualités ont leur propre page :
 * l'accueil n'en garde qu'un bouton dans le bandeau.
 */
final class HomeController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly TorrentBrowser $browser,
        private readonly PreferenceService $preferences,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        $userId = (int) $this->auth->id();

        return $this->render('home.index', $this->browser->home($userId) + [
            'title' => 'Accueil',
            'active' => 'home',
            'vueExclusive' => $this->preferences->get($userId, 'display.home_exclusive_view'),
            'vueLatest' => $this->preferences->get($userId, 'display.home_latest_view'),
        ]);
    }
}
