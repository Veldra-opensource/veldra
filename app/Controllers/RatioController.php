<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\AchievementRepository;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\RatioDetailService;

/**
 * Détail du ratio : ce que chaque torrent a rapporté au membre.
 *
 * Page de lecture pure, ouverte depuis le bouton « Détail » de la carte Ratio
 * du tableau de bord.
 */
final class RatioController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly RatioDetailService $ratio,
        private readonly AchievementRepository $achievements,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        $user = $this->auth->user();

        if ($user === null) {
            throw new ForbiddenException();
        }

        return $this->render('ratio.index', [
            'title' => 'Détail du ratio',
            'active' => 'dashboard',
            'ratio' => $this->ratio->forUser((int) $user->id, (int) $user->creditedUpload),
            'unlimitedRatio' => $this->achievements->hasUnlimitedRatio($user->id),
        ]);
    }
}
