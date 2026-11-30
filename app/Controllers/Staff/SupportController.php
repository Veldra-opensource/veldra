<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Staff;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\SupportRequestRepository;
use AtlasTorrent\Services\AuthService;

/**
 * Demandes d'aide déposées depuis la page de connexion.
 *
 * Le staff répond hors du site, à l'adresse laissée par le demandeur. Clôturer
 * efface cette adresse : elle n'avait qu'un usage.
 */
final class SupportController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly SupportRequestRepository $requests,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('staff.support', [
            'title' => 'Demandes d’aide',
            'active' => 'staff-support',
            'pending' => $this->requests->pending(),
            'handled' => $this->requests->handled(),
        ]);
    }

    public function close(Request $request): Response
    {
        $statut = $request->string('status') === 'rejected' ? 'rejected' : 'handled';

        $ferme = $this->requests->close(
            (int) $request->route('id'),
            (int) $this->auth->id(),
            $statut,
        );

        $this->flash(
            $ferme ? 'success' : 'danger',
            $ferme
                ? 'Demande clôturée, l’adresse de contact a été effacée.'
                : 'Cette demande a déjà été traitée.',
        );

        return $this->redirect('/moderation/demandes');
    }
}
