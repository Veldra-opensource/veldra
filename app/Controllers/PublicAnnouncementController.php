<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\Staff\AnnouncementService;

/**
 * Lecture publique d'une annonce (actualité).
 *
 * C'est la destination des notifications d'annonce : un membre clique sur la
 * cloche et atterrit ici, sur le post lui-même. Seules les annonces diffusées
 * sont lisibles — une annonce masquée répond 404.
 */
final class PublicAnnouncementController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AnnouncementService $announcements,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        $page = max(1, (int) $request->query('page', 1));
        $listing = $this->announcements->activePage($page);

        return $this->render('announcements.list', [
            'title' => 'Actualités',
            'active' => 'home',
            'items' => $listing['items'],
            'page' => $listing['page'],
            'pages' => $listing['pages'],
            'total' => $listing['total'],
        ]);
    }

    public function show(Request $request): Response
    {
        $announcement = $this->announcements->findActive((int) $request->route('id'));

        return $this->render('announcements.show', [
            'title' => (string) $announcement['title'],
            'active' => 'home',
            'announcement' => $announcement,
        ]);
    }
}
