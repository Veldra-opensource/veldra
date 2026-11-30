<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Http\Middleware;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Security\RateLimiter;
use AtlasTorrent\Core\Session\SessionStore;
use Closure;

/**
 * Plafonne les pages du catalogue consultées par session (anti-scraper).
 *
 * Un scraper aspire le catalogue page après page, bien plus vite qu'un
 * humain. Le compteur est indexé par l'empreinte hachée de l'identifiant de
 * session — jamais par IP, jamais persistant (politique Zero Log) — et
 * disparaît tout seul à l'expiration de la fenêtre.
 *
 * Les flux RSS et Torznab ne passent pas par ce verrou : ils sont faits pour
 * être consommés par des clients.
 */
final class ThrottleCatalog implements Middleware
{
    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly Config $config,
        private readonly SessionStore $session,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $key = 'scrape:session:' . hash_hmac(
            'sha256',
            $this->session->id(),
            (string) $this->config->get('app.key', ''),
        );

        $max = max(1, (int) $this->config->get('security.scrape.max_per_window', 60));
        $window = max(30, (int) $this->config->get('security.scrape.window_seconds', 60));

        if ($this->limiter->tooManyAttempts($key, $max)) {
            return new Response(
                'Trop de requêtes. Réessayez dans un moment.',
                429,
                ['Content-Type' => 'text/plain; charset=UTF-8'],
            );
        }

        $this->limiter->hit($key, $window);

        return $next($request);
    }
}
