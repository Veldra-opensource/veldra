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
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->session->start();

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

        // L'application mobile s'authentifie par jeton, jamais par cookie, et
        // ne renvoie pas celui qu'on lui pose : garder la session créerait un
        // fichier par requête — le chat interroge toutes les quelques
        // secondes. Elle est jetée dès la réponse produite.
        if (str_starts_with($request->path(), '/api/mobile/')) {
            try {
                return $next($request);
            } finally {
                $this->session->destroy();
            }
        }

        return $next($request);
    }
}
