<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

use AtlasTorrent\Core\Http\Middleware;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Security\Csrf;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use Closure;

/**
 * Démarre la session et met à disposition des vues ce qu'elles attendent
 * systématiquement : jeton CSRF et message flash.
 */
final class StartSession implements Middleware
{
    public function __construct(
        private readonly SessionStore $session,
        private readonly Csrf $csrf,
        private readonly View $view,
        private readonly \AtlasTorrent\Services\AuthService $auth,
        private readonly \AtlasTorrent\Services\RememberLoginService $remember,
        private readonly \AtlasTorrent\Services\LoginGate $gate,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        // L'application mobile s'authentifie par jeton, jamais par cookie. On
        // n'ouvre donc pas la session du navigateur : aucun fichier créé par
        // requête (le chat interroge souvent), et une requête forgée vers
        // l'API mobile ne peut ni lire ni détruire la session d'un membre
        // connecté au site. Les écritures éventuelles restent en mémoire.
        if (str_starts_with($request->path(), '/api/mobile/')) {
            $_SESSION = [];

            return $next($request);
        }

        $this->session->start();

        $proof = $this->session->get('__remember_proof');
        if (is_array($proof)) {
            $id = $this->auth->id();
            $stamp = $id === null ? null : $this->remember->stamp($id);
            if ($stamp === null || ($proof['expires'] ?? 0) <= time()
                || !hash_equals((string) ($proof['stamp'] ?? ''), $stamp)) {
                $this->auth->forget();
            }
        }
        if (!is_array($proof) && !$this->auth->check() && $request->method() === 'GET'
            && !str_starts_with($request->path(), '/api/')
            && !str_starts_with($request->path(), '/rss/')
            && !in_array($request->path(), ['/application/ouvrir-session','/deploy-clear'], true)) {
            $restored = $this->remember->restore($request, fn ($user): bool => $this->gate->allowRemembered($request, $user));
            if ($restored !== null) {
                $this->session->flush();
                $this->auth->login($restored['user_id']);
                $this->session->put('__remember_proof', $restored);
            }
        }

        $this->view->share('csrfToken', $this->csrf->token());
        $this->view->share('alert', $this->session->getFlash('alert'));

        // Un dépôt refusé comme doublon : la fiche existante est décrite dans
        // la vue d'upload (lien, titre), pas seulement dans le flash échappé.
        $duplicate = $this->session->getFlash('duplicate', []);

        // Erreurs de validation et saisie précédente, produites par la
        // redirection de retour au formulaire. Les secrets en sont exclus :
        // ils ne repartent jamais vers le navigateur.
        $errors = $this->session->getFlash('errors', []);
        $old = $this->session->getFlash('old', []);

        $this->view->share('duplicate', is_array($duplicate) ? $duplicate : []);
        $this->view->share('errors', is_array($errors) ? $errors : []);
        $this->view->share('old', is_array($old) ? $old : []);

        return $next($request);
    }
}
