<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Http;

use Closure;

/**
 * Contrat des middlewares HTTP.
 *
 * Un middleware décide de laisser passer la requête (en appelant $next) ou de
 * court-circuiter en retournant sa propre réponse. Il ne contient jamais de
 * logique métier : celle-ci appartient aux services.
 */
interface Middleware
{
    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response;
}
