<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Staff;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Staff\CommentModerationService;

/**
 * File de relecture des commentaires de torrents.
 *
 * Les commentaires étaient le seul contenu du site qu'on ne pouvait relire
 * qu'un torrent à la fois. Une série déposée à la chaîne restait donc
 * invisible tant que personne ne la signalait.
 */
final class CommentModerationController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly CommentModerationService $comments,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        $recherche = trim((string) $request->string('q'));

        return $this->render('moderation.comments', [
            'title' => 'Commentaires',
            'active' => 'moderation',
            'data' => $this->comments->queue($recherche, max(1, $request->integer('page', 1) ?? 1)),
        ]);
    }

    /**
     * Supprime les commentaires cochés.
     */
    public function destroy(Request $request): Response
    {
        $choisis = $request->input('comments', []);
        $ids = is_array($choisis) ? array_map('intval', array_keys($choisis)) : [];

        if ($ids === []) {
            $this->flash('error', 'Aucun commentaire sélectionné.');

            return $this->redirect('/moderation/commentaires');
        }

        $supprimes = $this->comments->delete($ids, (int) $this->auth->id());

        $this->flash(
            $supprimes > 0 ? 'success' : 'error',
            $supprimes > 0
                ? sprintf('%d commentaire%s supprimé%s.', $supprimes, $supprimes > 1 ? 's' : '', $supprimes > 1 ? 's' : '')
                : 'Aucun commentaire supprimé.',
        );

        return $this->redirect('/moderation/commentaires');
    }
}
