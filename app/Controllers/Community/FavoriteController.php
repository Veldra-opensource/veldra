<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Community;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Torrent\TorrentBrowser;

/**
 * Page « Favoris » : les torrents enregistrés par le membre.
 *
 * La lecture délègue à TorrentBrowser (même catalogue, même hydratation des
 * compteurs) ; l'ajout/retrait reste géré par les routes des torrents.
 */
final class FavoriteController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly TorrentBrowser $browser,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        $page = max(1, $request->integer('page', 1) ?? 1);

        return $this->render('favorites.index', [
            'title' => 'Favoris',
            'active' => 'favorites',
            'favorites' => $this->browser->favorites((int) $this->auth->id(), $page),
        ]);
    }
}
