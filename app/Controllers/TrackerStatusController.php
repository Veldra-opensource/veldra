<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\TrackerStatusService;

/**
 * État du tracker pour le voyant de la barre du haut, rafraîchi en arrière-plan.
 */
final class TrackerStatusController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly TrackerStatusService $status,
    ) {
        parent::__construct($view, $session);
    }

    public function show(): Response
    {
        $etat = $this->status->refresh();

        return new JsonResponse([
            'online' => $etat['online'],
            'peers' => $etat['peers'],
            'checked_at' => date('H\hi', $etat['checked_at']),
        ]);
    }
}
