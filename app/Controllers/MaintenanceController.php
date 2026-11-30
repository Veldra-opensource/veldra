<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Staff\MaintenanceService;

/**
 * Outils de maintenance (FEATURES.md — Administration).
 *
 * Chaque action est tracée dans le journal de modération : mettre le site hors
 * ligne ou purger un cache n'est pas anodin, et doit rester attribuable.
 */
final class MaintenanceController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly MaintenanceService $maintenance,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        return $this->render('admin.maintenance.index', [
            'title' => 'Maintenance',
            'active' => 'admin-maintenance',
            'maintenance' => $this->maintenance->isMaintenance(),
        ]);
    }

    public function action(Request $request): Response
    {
        $action = $request->string('action');
        $staffId = (int) $this->auth->id();

        switch ($action) {
            case 'maintenance_on':
                $this->maintenance->setMaintenance(true, $staffId);
                $this->flash('success', 'Mode maintenance activé.');
                break;

            case 'maintenance_off':
                $this->maintenance->setMaintenance(false, $staffId);
                $this->flash('success', 'Mode maintenance levé.');
                break;

            case 'clear_cache':
                $this->maintenance->clearCache($staffId);
                $this->flash('success', 'Cache purgé.');
                break;

            case 'rebuild_counters':
                $count = $this->maintenance->rebuildCounters($staffId);
                $this->flash('success', sprintf('%d forums resynchronisés.', $count));
                break;

            default:
                throw new ForbiddenException('Action de maintenance inconnue.');
        }

        return $this->back($request, '/administration/maintenance');
    }
}
