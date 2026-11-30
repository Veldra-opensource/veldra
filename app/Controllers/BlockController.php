<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\BlockService;

/**
 * Membres bloqués.
 *
 * Recours à la main de chacun, en attendant qu'un signalement soit traité.
 */
final class BlockController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly BlockService $blocks,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('settings.blocks', [
            'title' => 'Membres bloqués',
            'active' => 'settings',
            'section' => 'blocages',
            'blocks' => $this->blocks->listFor((int) $this->auth->id()),
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $this->validate($request, [
            'username' => 'required|string|min:3|max:32',
        ], [
            'username.required' => 'Indiquez le pseudo à bloquer.',
        ]);

        $this->flash('success', $this->blocks->block(
            (int) $this->auth->id(),
            (string) $data['username'],
        ));

        return $this->back($request, '/parametres/blocages');
    }

    public function destroy(Request $request): Response
    {
        $this->blocks->unblock((int) $this->auth->id(), (int) $request->route('id'));
        $this->flash('success', 'Membre débloqué.');

        return $this->redirect('/parametres/blocages');
    }
}
