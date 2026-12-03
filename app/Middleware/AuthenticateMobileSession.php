<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Security\RateLimiter;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Services\Api\ApiContext;
use AtlasTorrent\Services\Mobile\MobileSessionService;
use AtlasTorrent\Services\PermissionService;

/**
 * Authentifie une requête `/api/mobile/v1` par jeton de session mobile.
 *
 * Le jeton n'est accepté que dans `Authorization: Bearer` : jamais dans l'URL,
 * où il finirait dans un historique ou un journal de proxy. Rien ne passe par
 * le cookie de session, ce qui rend la protection CSRF sans objet ici — une
 * page tierce ne peut pas fixer cet en-tête.
 *
 * Toutes les réponses sont en JSON, y compris la maintenance : l'application
 * ne sait pas afficher une page HTML.
 */
final class AuthenticateMobileSession
{
    /** Requêtes autorisées par minute et par compte (le chat interroge souvent). */
    private const PAR_MINUTE = 240;

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly RateLimiter $limiter,
        private readonly ApiContext $context,
        private readonly SettingRepository $settings,
        private readonly PermissionService $permissions,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $entete = trim((string) $request->header('Authorization'));
        $jeton = stripos($entete, 'Bearer ') === 0 ? trim(substr($entete, 7)) : '';

        if ($jeton === '') {
            return self::refus(401, 'session_manquante', 'Connectez-vous pour continuer.');
        }

        $session = $this->sessions->resolve($jeton);

        if ($session === null || !$this->sessions->enabled()) {
            return self::refus(401, 'session_invalide', 'Votre session a expiré. Reconnectez-vous.');
        }

        $userId = $session['user_id'];

        if ($this->settings->boolean('site.maintenance', false)
            && !$this->permissions->has($userId, 'admin.access')
        ) {
            return self::refus(503, 'maintenance', 'Le site est en maintenance. Réessayez dans un moment.');
        }

        $cle = 'mobile:' . $userId;

        if ($this->limiter->tooManyAttempts($cle, self::PAR_MINUTE)) {
            return self::refus(429, 'trop_de_requetes', 'Trop de requêtes : réessayez dans une minute.');
        }

        $this->limiter->hit($cle, 60);
        $this->context->bindMobileSession($userId, $session['id'], MobileSessionService::SCOPE, $session['elevated']);

        return $next($request);
    }

    public static function refus(int $status, string $code, string $message): Response
    {
        return new JsonResponse(['error' => $code, 'message' => $message], $status);
    }
}
