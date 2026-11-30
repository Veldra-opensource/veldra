<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\Staff\Console\OwnerConsoleGate;
use Closure;

/**
 * Console du propriétaire : console allumée, rôle propriétaire, puis les
 * contrôles de toute page de maintenance (permission et code secret récent).
 *
 * Pour tout autre compte, ou console éteinte, la page n'existe pas (404) :
 * inutile d'annoncer qu'il y a quelque chose à forcer.
 */
final class RequireOwnerConsole extends RequirePermission
{
    public function __construct(
        AuthService $auth,
        PermissionService $permissions,
        SessionStore $session,
        private readonly OwnerConsoleGate $gate,
    ) {
        parent::__construct($auth, $permissions, $session);
    }

    protected function permission(): string
    {
        return 'admin.maintenance';
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->gate->allows($this->auth->user())) {
            throw new NotFoundException();
        }

        return parent::handle($request, $next);
    }
}
