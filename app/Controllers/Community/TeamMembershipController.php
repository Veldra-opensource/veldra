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
use AtlasTorrent\Services\Community\TeamMembershipService;

/**
 * Adhésion à une team : demande du membre, décision du responsable.
 *
 * Les droits (responsable ou non) sont vérifiés par TeamMembershipService ;
 * le contrôleur relaie et transforme un refus métier en message lisible.
 */
final class TeamMembershipController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly TeamMembershipService $membership,
    ) {
        parent::__construct($view, $session);
    }

    public function join(Request $request): Response
    {
        $created = $this->membership->requestJoin($this->slug($request), $this->userId());

        $this->flash('success', $created
            ? 'Demande envoyée au responsable de la team.'
            : 'Votre demande est déjà entre les mains du responsable.');

        return $this->toTeam($request);
    }

    public function cancel(Request $request): Response
    {
        $this->membership->cancelJoin($this->slug($request), $this->userId());

        $this->flash('success', 'Demande d\'adhésion retirée.');

        return $this->toTeam($request);
    }

    public function leave(Request $request): Response
    {
        return $this->attempt(
            $request,
            'Vous avez quitté la team.',
            fn () => $this->membership->leave($this->slug($request), $this->userId()),
        );
    }

    public function accept(Request $request): Response
    {
        $accepted = $this->membership->accept($this->slug($request), $this->userId(), $this->member($request));

        $this->flash($accepted ? 'success' : 'danger', $accepted
            ? 'Nouveau membre accueilli dans la team.'
            : 'Cette demande n\'existe plus.');

        return $this->toTeam($request);
    }

    public function refuse(Request $request): Response
    {
        $this->membership->refuse($this->slug($request), $this->userId(), $this->member($request));

        $this->flash('success', 'Demande d\'adhésion refusée.');

        return $this->toTeam($request);
    }

    public function remove(Request $request): Response
    {
        return $this->attempt(
            $request,
            'Membre retiré de la team.',
            fn () => $this->membership->remove($this->slug($request), $this->userId(), $this->member($request)),
        );
    }

    public function promote(Request $request): Response
    {
        return $this->attempt(
            $request,
            'Nouveau responsable désigné.',
            fn () => $this->membership->promote($this->slug($request), $this->userId(), $this->member($request)),
        );
    }

    /**
     * Exécute l'action ; un refus métier porteur d'un message s'affiche en
     * bandeau sur la fiche plutôt qu'en page d'erreur.
     */
    private function attempt(Request $request, string $success, callable $action): Response
    {
        try {
            $action();
            $this->flash('success', $success);
        } catch (ForbiddenException $refus) {
            $this->flash('danger', $refus->getMessage());
        }

        return $this->toTeam($request);
    }

    private function toTeam(Request $request): Response
    {
        return $this->redirect('/teams/' . rawurlencode($this->slug($request)));
    }

    private function slug(Request $request): string
    {
        return (string) $request->route('slug');
    }

    private function member(Request $request): int
    {
        return (int) $request->route('userId');
    }

    private function userId(): int
    {
        return (int) $this->auth->id();
    }
}
