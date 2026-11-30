<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

use AtlasTorrent\Core\Http\Middleware;
use AtlasTorrent\Core\Http\RedirectResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Services\AuthService;
use Closure;

/**
 * Réserve une route aux visiteurs.
 *
 * Évite qu'un utilisateur déjà connecté n'atteigne les pages de connexion ou
 * d'inscription, où une nouvelle authentification n'aurait pas de sens.
 */
final class RedirectIfAuthenticated implements Middleware
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        return $this->auth->check() ? new RedirectResponse('/') : $next($request);
    }
}
