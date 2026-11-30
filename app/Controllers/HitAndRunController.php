<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Services\RestrictionDecayService;
use AtlasTorrent\Services\Staff\AdminUserService;
use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\HitAndRunService;

/**
 * Hit & Run du membre : ses obligations de seed.
 *
 * Vit dans les réglages du compte : ce sont les obligations de la personne
 * connectée, au même titre que sa sécurité ou ses clés d'accès.
 *
 * Page de lecture pure : chaque téléchargement privé crée une obligation
 * (seed un temps donné avant l'échéance). Le membre voit l'avancement du seed
 * relevé par le tracker et le statut de chaque ligne ; il ne peut rien
 * modifier — la levée est une décision du staff.
 */
final class HitAndRunController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly HitAndRunService $hitAndRuns,
        private readonly Config $config,
        private readonly RestrictionDecayService $decay,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        $user = $this->auth->user();

        if ($user === null) {
            throw new ForbiddenException();
        }

        $perPage = (int) $this->config->get('site.pagination.hit_and_runs', 15);
        $page = max(1, $request->integer('page', 1) ?? 1);
        $scope = $request->string('scope', 'infractions');

        return $this->render('settings.hit-and-run', [
            'title' => 'Hit & Run',
            'active' => 'settings',
            'section' => 'hit-and-run',
            'page' => $page,
            'scope' => $scope === 'all' ? 'all' : 'infractions',
            'data' => $this->hitAndRuns->overviewForUser(
                (int) $user->id,
                $page,
                max(1, $perPage),
                $scope,
            ),
            'requiredHours' => (int) round($this->hitAndRuns->seedtimeRequired() / 3600),
            'graceDays' => $this->hitAndRuns->graceDays(),
            'restrictionLevel' => $user->restrictionLevel,
            'restrictionSteps' => $this->hitAndRuns->restrictionSteps(),
            'decayDays' => $this->hitAndRuns->infractionDecayDays(),
            'restrictionLevels' => AdminUserService::RESTRICTION_LEVELS,
            'restrictionDetails' => AdminUserService::RESTRICTION_DETAILS,
            'schedule' => $this->decay->scheduleFor((int) $user->id, $user->restrictionLevel),
        ]);
    }
}
