<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Staff;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Donation\DonationStaffService;

/**
 * File d'attente des dons crypto/virement, en attente de validation humaine.
 */
final class DonationStaffController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly DonationStaffService $staff,
        private readonly Config $config,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        $page = max(1, (int) $request->query('page', '1'));
        $perPage = max(1, (int) $this->config->get('site.pagination.donations', 20));

        return $this->render('staff.donations.index', [
            'title' => 'Dons en attente',
            'active' => 'moderation',
            'queue' => $this->staff->queue($page, $perPage),
            'page' => $page,
        ]);
    }

    public function approve(Request $request): Response
    {
        $result = $this->staff->validate((int) $request->route('id'), (int) $this->auth->id());
        $this->flash($result['ok'] ? 'success' : 'error', $result['message']);

        return $this->back($request, '/moderation/dons');
    }

    public function reject(Request $request): Response
    {
        $reason = trim((string) $request->input('reason', ''));
        $result = $this->staff->reject((int) $request->route('id'), (int) $this->auth->id(), $reason);
        $this->flash($result['ok'] ? 'success' : 'error', $result['message']);

        return $this->back($request, '/moderation/dons');
    }
}
