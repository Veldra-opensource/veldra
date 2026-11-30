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
 * Paramètres du site, côté administration.
 *
 * L'écran n'affiche que les paramètres existants et n'enregistre que ceux qui
 * existent déjà : un formulaire ne peut pas créer une clé à la volée.
 */
final class AdminSettingsController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly SiteSettingsService $settings,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        return $this->render('admin.settings.index', [
            'title' => 'Paramètres du site',
            'active' => 'admin-settings',
            'groups' => $this->settings->groups(),
        ]);
    }

    public function update(Request $request): Response
    {
        // Les champs arrivent dans `reglages[clé]` : PHP mange les points d'un
        // nom de premier niveau, ce qui rendait chaque clé méconnaissable.
        $valeurs = $request->input('reglages', []);

        if (!is_array($valeurs)) {
            $valeurs = [];
        }

        $saved = $this->settings->save((int) $this->auth->id(), $valeurs);

        $this->flash(
            'success',
            $saved > 0 ? 'Paramètres enregistrés.' : 'Aucun paramètre modifié.',
        );

        return $this->back($request, '/administration/parametres');
    }
}
