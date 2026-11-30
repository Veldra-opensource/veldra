<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Community;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\BonusService;
use AtlasTorrent\Services\Community\RewardsService;

/**
 * Page « Récompenses » : badges, progression et compteurs.
 *
 * Elle ne dépense rien. Tout ce qui s'échange contre des points bonus est passé
 * en boutique (ShopController) : un membre qui cherche où dépenser ne doit pas
 * avoir à deviner laquelle des deux pages porte quoi.
 */
final class RewardController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly RewardsService $rewards,
        private readonly BonusService $bonus,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('rewards.index', [
            'title' => 'Récompenses',
            'active' => 'rewards',
            'rewards' => $this->rewards->forUser((int) $this->auth->id()),
        ]);
    }

    /**
     * Historique paginé des points bonus : chaque gain, chaque dépense.
     */
    public function history(Request $request): Response
    {
        $page = max(1, (int) $request->query('page', '1'));

        return $this->render('rewards.history', [
            'title' => 'Historique des points bonus',
            'active' => 'rewards',
            'history' => $this->bonus->historyFor((int) $this->auth->id(), $page),
        ]);
    }
}
