<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Community;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Community\TeamRequestService;

/**
 * Demande de création de team par un membre.
 *
 * Le membre décrit sa team et justifie qu'elle est la sienne ; le staff
 * tranche depuis la modération (TeamRequestModerationController).
 */
final class TeamRequestController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly TeamRequestService $requests,
    ) {
        parent::__construct($view, $session);
    }

    public function create(): Response
    {
        return $this->render('teams.request', [
            'title' => 'Demander une team',
            'active' => 'teams',
            ...$this->requests->forMember((int) $this->auth->id()),
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $this->validate($request, [
            'name' => 'required|string|min:2|max:64',
            'description' => 'nullable|string|max:2000',
            'color' => 'nullable|regex:/^#[0-9a-fA-F]{6}$/',
            'proof' => 'required|string|min:30|max:4000',
        ], [
            'color.regex' => 'La couleur doit être un code hexadécimal (ex. #58a6ff).',
            'proof.min' => 'Donnez au staff de quoi vérifier : des liens et quelques phrases d\'explication.',
        ]);

        $this->requests->submit(
            (int) $this->auth->id(),
            trim((string) $data['name']),
            $this->nullable((string) $data['description']),
            $this->nullable((string) $data['color']),
            trim((string) $data['proof']),
        );

        $this->flash('success', 'Demande envoyée au staff. Vous serez notifié de sa décision.');

        return $this->redirect('/teams/demande');
    }

    public function withdraw(Request $request): Response
    {
        $withdrawn = $this->requests->withdraw((int) $this->auth->id(), (int) $request->route('id'));

        $this->flash($withdrawn ? 'success' : 'danger', $withdrawn
            ? 'Demande retirée.'
            : 'Cette demande n\'est plus en attente.');

        return $this->redirect('/teams/demande');
    }

    private function nullable(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
