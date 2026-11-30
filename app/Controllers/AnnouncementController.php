<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Staff\AnnouncementService;

/**
 * Annonces officielles, côté administration.
 *
 * Publier, masquer, réactiver et supprimer sont des mutations tracées ; le
 * formulaire de publication rend le Markdown une seule fois au moment de
 * l'écriture.
 */
final class AnnouncementController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly AnnouncementService $announcements,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        return $this->render('announcements.index', [
            'title' => 'Actualités',
            'active' => 'announcements',
            'data' => $this->announcements->list(max(1, $request->integer('page', 1) ?? 1)),
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $this->validate($request, [
            'title' => 'required|string|max:120',
            'content' => 'required|string|max:20000',
        ]);

        $this->announcements->publish(
            (string) $data['title'],
            (string) $data['content'],
            (int) $this->auth->id(),
        );

        $this->flash('success', 'Annonce publiée.');

        return $this->back($request, '/administration/annonces');
    }

    public function toggle(Request $request): Response
    {
        $active = $request->string('action') === 'activate';

        $this->announcements->setActive((int) $request->route('id'), $active, (int) $this->auth->id());

        $this->flash('success', $active ? 'Annonce réactivée.' : 'Annonce masquée.');

        return $this->back($request, '/administration/annonces');
    }

    public function destroy(Request $request): Response
    {
        $this->announcements->delete((int) $request->route('id'), (int) $this->auth->id());

        $this->flash('success', 'Annonce supprimée.');

        return $this->back($request, '/administration/annonces');
    }
}
