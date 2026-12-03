<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Core\Http\Middleware;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Security\Csrf;
use Closure;

/**
 * Vérifie le jeton CSRF sur toute requête mutante.
 *
 * La vérification est centralisée ici plutôt que laissée aux contrôleurs :
 * un oubli deviendrait sinon une faille silencieuse (SECURITY.md).
 */
final class VerifyCsrfToken implements Middleware
{
    /** Verbes considérés comme sûrs (RFC 9110) et donc exemptés. */
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * URI exemptées. À n'utiliser que pour des points d'entrée authentifiés
     * autrement — l'API interne du tracker, par exemple, qui s'authentifie par
     * clé serveur à serveur.
     *
     * @var array<int, string>
     */
    private const EXCLUDED = [
        '/api/internal/*',
        // Application mobile : authentifiée par `Authorization: Bearer`, jamais
        // par le cookie — une page tierce ne peut ni lire ni fixer cet en-tête.
        // La connexion n'agit sur aucune session existante.
        '/api/mobile/*',
        // Webhook Stripe : appelé serveur à serveur, authentifié par la
        // signature du corps (StripeClient), jamais par un jeton de session.
        '/webhooks/stripe',
        // Vidage des caches après déploiement : appelé serveur à serveur,
        // authentifié par jeton (Authorization: Bearer), jamais par session.
        '/deploy-clear',
        // Échange d'un code d'autorisation d'application : n'agit sur aucune
        // session, la preuve est le code à usage unique et le secret PKCE.
        '/api/v1/application/jeton',
        // Ouverture du site par Veldra Upload : la preuve est un code à usage
        // unique obtenu par jeton, et l'en-tête X-Veldra-Upload, qu'aucun
        // formulaire ne peut poser (AppAuthorizationController::openSession).
        '/application/ouvrir-session',
        // Demande de ce code : authentifiée par jeton (Authorization: Bearer).
        '/api/v1/application/session-site',
    ];

    public function __construct(private readonly Csrf $csrf)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldVerify($request) && !$this->csrf->isValid($this->tokenFrom($request))) {
            // 419 plutôt que 403 : la cause la plus fréquente est une session
            // expirée, pas une attaque. Le message doit rester actionnable.
            throw new HttpException(419, 'Votre session a expiré. Rechargez la page et réessayez.');
        }

        return $next($request);
    }

    private function shouldVerify(Request $request): bool
    {
        // Cette route exige un jeton Bearer, jamais la session du navigateur.
        if ($request->isMethod('POST') && $request->path() === '/api/v1/torrents') {
            return false;
        }

        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return false;
        }

        foreach (self::EXCLUDED as $pattern) {
            if (fnmatch($pattern, $request->path())) {
                return false;
            }
        }

        return true;
    }

    private function tokenFrom(Request $request): ?string
    {
        $token = $request->input(Csrf::FIELD);

        if (is_string($token) && $token !== '') {
            return $token;
        }

        return $request->header(Csrf::HEADER);
    }
}
