<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

use AtlasTorrent\Core\Http\Middleware;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\PermissionService;
use Closure;

/**
 * Bloque le site quand le mode maintenance est actif.
 *
 * Seuls les administrateurs (permission admin.access) gardent accès : ils
 * doivent pouvoir lever le mode maintenance. La déconnexion reste ouverte pour
 * qu'un membre puissant sortir.
 */
final class CheckMaintenanceMode implements Middleware
{
    /**
     * Chemins que la maintenance ne ferme pas.
     *
     * La connexion en fait partie, et c'est indispensable : la maintenance se
     * lève depuis l'administration, qui exige d'être connecté. En fermant
     * `/connexion`, un administrateur déconnecté — ou dont la session a
     * expiré — se retrouvait enfermé dehors, sans autre issue qu'une
     * modification en base.
     *
     * L'ouvrir ne laisse entrer personne : `LoginController` refuse d'ouvrir
     * une session à qui n'a pas `admin.access` tant que la maintenance dure.
     *
     * @var array<int, string>
     */
    private const EXEMPT_PATHS = [
        '/connexion',
        '/deconnexion',
    ];

    public function __construct(
        private readonly SettingRepository $settings,
        private readonly AuthService $auth,
        private readonly PermissionService $permissions,
        private readonly View $view,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->settings->boolean('site.maintenance', false)) {
            return $next($request);
        }

        // L'application mobile gère la maintenance elle-même, en JSON et
        // d'après le compte du jeton (AuthenticateMobileSession).
        if (in_array($request->path(), self::EXEMPT_PATHS, true)
            || str_starts_with($request->path(), '/api/mobile/')
        ) {
            return $next($request);
        }

        if ($this->permissions->has($this->auth->id(), 'admin.access')) {
            return $next($request);
        }

        return Response::html(
            $this->view->render('errors.maintenance', ['title' => 'Maintenance']),
            503,
        );
    }
}
