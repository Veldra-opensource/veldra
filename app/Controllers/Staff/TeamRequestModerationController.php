<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Staff;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\ValidationException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Community\TeamRequestService;

/**
 * File des demandes de team, côté staff (permission team.manage).
 *
 * Accepter crée la team et en nomme le demandeur responsable ; refuser
 * exige un motif, transmis au demandeur sur sa page de demande.
 */
final class TeamRequestModerationController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly TeamRequestService $requests,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('staff.teams.requests', [
            'title' => 'Demandes de team',
            'active' => 'moderation',
            ...$this->requests->queue(),
        ]);
    }

    public function accept(string $id): Response
    {
        try {
            $slug = $this->requests->accept((int) $id, (int) $this->auth->id());
            $this->flash('success', 'Team créée : le demandeur en est le responsable (/teams/' . $slug . ').');
        } catch (ValidationException $refus) {
            $this->flash('danger', $this->firstError($refus));
        }

        return $this->redirect('/moderation/teams/demandes');
    }

    public function refuse(Request $request, string $id): Response
    {
        $data = $this->validate($request, [
            'reason' => 'required|string|min:5|max:500',
        ], [
            'reason.required' => 'Indiquez le motif du refus : le demandeur le lira.',
            'reason.min' => 'Indiquez le motif du refus : le demandeur le lira.',
        ]);

        try {
            $this->requests->refuse((int) $id, (int) $this->auth->id(), trim((string) $data['reason']));
            $this->flash('success', 'Demande refusée, motif transmis au demandeur.');
        } catch (ValidationException $refus) {
            $this->flash('danger', $this->firstError($refus));
        }

        return $this->redirect('/moderation/teams/demandes');
    }

    private function firstError(ValidationException $exception): string
    {
        foreach ($exception->errors() as $messages) {
            return (string) ($messages[0] ?? 'Action impossible.');
        }

        return 'Action impossible.';
    }
}
