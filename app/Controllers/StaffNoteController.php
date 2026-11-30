<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\Staff\StaffNoteService;

/**
 * Notes partagées du staff — post-it à côté du chat.
 *
 * Création et suppression en AJAX depuis le panneau latéral du chat,
 * lecture individuelle sur une page dédiée pour les notes longues.
 */
final class StaffNoteController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly StaffNoteService $notes,
    ) {
        parent::__construct($view, $session);
    }

    /**
     * Création d'une note (AJAX ou formulaire classique).
     */
    public function store(Request $request): Response
    {
        $title = trim($request->string('title'));
        $content = trim($request->string('content'));
        $color = $request->string('color');

        if ($title === '' || $content === '') {
            if ($this->isAjax($request)) {
                return new JsonResponse(['error' => 'Titre et contenu requis'], 422);
            }
            $this->flash('error', 'Titre et contenu requis.');
            return $this->redirect('/moderation/chat');
        }

        $id = $this->notes->create(
            (int) $this->auth->id(),
            $title,
            $content,
            $color,
        );

        if ($this->isAjax($request)) {
            $note = $this->notes->find($id);
            return new JsonResponse(['ok' => true, 'note' => $note]);
        }

        $this->flash('success', 'Note créée.');
        return $this->redirect('/moderation/chat');
    }

    /**
     * Lecture d'une note individuelle.
     */
    public function show(Request $request): Response
    {
        $note = $this->notes->find((int) $request->route('id'))
            ?? throw new NotFoundException('Note introuvable.');

        return $this->render('moderation.note', [
            'title' => 'Note du staff',
            'active' => 'staff-chat',
            'note' => $note,
        ]);
    }

    /**
     * Suppression d'une note (AJAX).
     */
    public function destroy(Request $request): Response
    {
        $id = (int) $request->route('id');
        $this->notes->delete($id);

        if ($this->isAjax($request)) {
            return new JsonResponse(['ok' => true]);
        }

        $this->flash('success', 'Note supprimée.');
        return $this->redirect('/moderation/chat');
    }

    private function isAjax(Request $request): bool
    {
        return $request->header('X-Requested-With') === 'XMLHttpRequest'
            || str_contains((string) $request->header('Accept'), 'application/json');
    }
}
