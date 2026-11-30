<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Staff;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\Staff\StatisticsService;

/**
 * Chiffres du site.
 */
final class StatisticsController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly StatisticsService $statistics,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('admin.statistics', [
            'title' => 'Statistiques',
            'active' => 'admin-statistics',
            'stats' => $this->statistics->overview(),
        ]);
    }
}
