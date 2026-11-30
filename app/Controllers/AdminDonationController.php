<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Staff\SiteSettingsService;

/**
 * Réglages de la page Donation, à l'écart des paramètres généraux.
 *
 * Les mélanger à la longue liste de `/administration/parametres` les aurait
 * rendus difficiles à retrouver — un module qui se configure aussi souvent
 * mérite son propre écran.
 */
final class AdminDonationController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly SiteSettingsService $settings,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('admin.donation', [
            'title' => 'Donation',
            'active' => 'admin-donation',
            'settings' => $this->settings->donationSettings(),
        ]);
    }

    public function update(Request $request): Response
    {
        $valeurs = $request->input('reglages', []);

        if (!is_array($valeurs)) {
            $valeurs = [];
        }

        $saved = $this->settings->save((int) $this->auth->id(), $valeurs);

        $this->flash(
            'success',
            $saved > 0 ? 'Réglages enregistrés.' : 'Aucun réglage modifié.',
        );

        return $this->back($request, '/administration/donation');
    }
}
