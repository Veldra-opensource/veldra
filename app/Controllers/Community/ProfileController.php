<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Community;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Community\ProfileService;

/**
 * Profil public d'un membre.
 *
 * Trois entrées vers la même page, parce que trois endroits du site y menaient
 * déjà : « Mon profil » du menu, un pseudo dans la recherche, un identifiant
 * dans la file des signalements. Les faire converger ici évite d'avoir à
 * réécrire les liens existants — et surtout, plus aucun d'eux ne tombe en 404.
 */
final class ProfileController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly ProfileService $profiles,
    ) {
        parent::__construct($view, $session);
    }

    /**
     * Le profil du membre connecté.
     */
    public function mine(): Response
    {
        return $this->present($this->profiles->forId((int) $this->auth->id(), (int) $this->auth->id()));
    }

    public function show(Request $request): Response
    {
        $pseudo = (string) $request->route('username');

        return $this->present($this->profiles->forUsername($pseudo, (int) $this->auth->id()));
    }

    /**
     * Accès par identifiant : utilisé par la file des signalements, où seul
     * l'identifiant du compte signalé est connu.
     */
    public function showById(Request $request): Response
    {
        return $this->present(
            $this->profiles->forId((int) $request->route('id'), (int) $this->auth->id()),
        );
    }

    /**
     * @param array<string, mixed> $profile
     */
    private function present(array $profile): Response
    {
        return $this->render('profile.show', $profile + [
            'title' => $profile['user']->username,
            'active' => $profile['isSelf'] ? 'profile' : '',
        ]);
    }
}
