<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Community;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\Community\RankingsService;

/**
 * Page « Classements » : les cinq classements communautaires.
 */
final class RankingController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly RankingsService $rankings,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('rankings.index', [
            'title' => 'Classements',
            'active' => 'rankings',
            'rankings' => $this->rankings->index(),
        ]);
    }
}
