<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Community;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\InvitationService;

/**
 * Invitations d'un membre : émission, suivi, révocation.
 */
final class InvitationController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly InvitationService $invitations,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        $userId = (int) $this->auth->id();

        return $this->render('invitations.index', [
            'title' => 'Invitations',
            'active' => 'settings',
            'remaining' => $this->invitations->remaining($userId),
            'canInvite' => $this->invitations->canInvite($userId),
            'unlimitedInvites' => $this->invitations->hasUnlimitedInvites($userId),
            'invitations' => $this->invitations->listFor($userId),
            'inviteOnly' => $this->invitations->inviteOnly(),
        ]);
    }

    public function store(Request $request): Response
    {
        try {
            $code = $this->invitations->create(
                (int) $this->auth->id(),
                (string) $request->string('note'),
            );
        } catch (ForbiddenException $refus) {
            $this->flash('danger', $refus->getMessage());

            return $this->redirect('/parametres/invitations');
        }

        $this->flash('success', 'Invitation créée : ' . $code);

        return $this->redirect('/parametres/invitations');
    }

    public function revoke(Request $request): Response
    {
        $retiree = $this->invitations->revoke(
            (int) $request->route('id'),
            (int) $this->auth->id(),
        );

        $this->flash(
            $retiree ? 'success' : 'danger',
            $retiree
                ? 'Invitation retirée.'
                : 'Cette invitation ne peut plus être retirée.',
        );

        return $this->redirect('/parametres/invitations');
    }
}
