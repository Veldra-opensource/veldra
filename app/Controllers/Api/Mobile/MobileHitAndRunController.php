<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api\Mobile;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Services\HitAndRunSeedProgress;
use AtlasTorrent\Services\HitAndRunService;
use AtlasTorrent\Services\Mobile\MobileAdminPresenter;
use AtlasTorrent\Services\Mobile\MobileGuard;

/**
 * Hit & Run du membre et suivi du seed, côté application mobile.
 *
 * Mêmes données que la page Paramètres → Hit & Run du site, enrichies de
 * l'état de seed en direct (en seed, temps restant) relevé par le tracker.
 * Lecture seule : seule l'équipe peut lever une obligation.
 */
final class MobileHitAndRunController
{
    public function __construct(
        private readonly MobileGuard $guard,
        private readonly HitAndRunService $hitAndRuns,
        private readonly HitAndRunSeedProgress $progress,
        private readonly MobileAdminPresenter $present,
        private readonly Config $config,
    ) {
    }

    public function index(Request $request): Response
    {
        $userId = $this->guard->userId();
        $scope = $request->string('scope', 'all') === 'infractions' ? 'infractions' : 'all';
        $data = $this->hitAndRuns->overviewForUser(
            $userId,
            max(1, (int) $request->query('page', 1)),
            max(1, (int) $this->config->get('site.pagination.hit_and_runs', 15)),
            $scope,
        );

        return new JsonResponse($this->present->clean([
            'scope' => $scope,
            'items' => $this->progress->enrich($data['items']),
            'stats' => $data['stats'],
            'total' => $data['total'],
            'pages' => $data['pages'],
            'required_hours' => (int) round($this->hitAndRuns->seedtimeRequired() / 3600),
            'grace_days' => $this->hitAndRuns->graceDays(),
        ]));
    }
}
