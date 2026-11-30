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
use AtlasTorrent\Services\Staff\StaffChatAttachmentService;
use AtlasTorrent\Services\Staff\StaffChatService;
use AtlasTorrent\Services\Staff\StaffNoteService;

/**
 * Chat interne du staff.
 *
 * L'accès est gardé par le middleware `staff.chat`. Le contrôleur
 * gère le rendu initial (GET /), les actions AJAX (envoi, polling,
 * présence, lectures), les pièces jointes (images WebP) et la suppression.
 */
final class StaffChatController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly PermissionService $permissions,
        private readonly StaffChatService $chat,
        private readonly StaffChatAttachmentService $attachments,
        private readonly StaffNoteService $notes,
    ) {
        parent::__construct($view, $session);
    }

    /* ── Rendu initial ────────────────────────────────────────────────────── */

    public function index(Request $request): Response
    {
        $query = trim($request->string('q'));
        $messages = $query === '' ? $this->chat->recent() : $this->chat->search($query);

        // Récupérer les pièces jointes pour tous les messages affichés.
        $messageIds = array_map(static fn (array $m): int => (int) $m['id'], $messages);
        $attachmentsByMessage = $this->chat->attachmentsForMessages($messageIds);

        foreach ($messages as &$message) {
            $mid = (int) $message['id'];
            $message['attachments'] = $attachmentsByMessage[$mid] ?? [];
        }
        unset($message);

        return $this->render('moderation.chat', [
            'title' => 'Chat du staff',
            'active' => 'staff-chat',
            'messages' => $messages,
            'search' => $query,
            'can_delete_any' => $this->permissions->has((int) $this->auth->id(), 'admin.access'),
            'current_user_id' => (int) $this->auth->id(),
            'last_id' => $this->chat->latestId(),
            'notes' => $this->notes->recent(15),
        ]);
    }

    /* ── Envoi de message (AJAX ou formulaire) ────────────────────────────── */

    public function send(Request $request): Response
    {
        $userId = (int) $this->auth->id();
        $content = trim($request->string('content'));
        $files = $request->files('attachment');
        $file = $files[0] ?? null;

        // Un message peut contenir juste une image (pas de texte).
        $hasFile = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;

        if ($content === '' && !$hasFile) {
            return $this->jsonResponse(['error' => 'Message vide'], 422);
        }

        // Insérer le message (chiffré).
        $id = $this->chat->post($userId, $content !== '' ? $content : '📷');
        $this->chat->setTyping($userId, false);

        // Traiter la pièce jointe s'il y en a une.
        $attachmentData = null;
        if ($hasFile) {
            try {
                $image = $this->attachments->store($file);
                $this->attachments->attach($id, $image);
                $attachmentData = $image;
            } catch (\Throwable $e) {
                // L'image a échoué mais le message est déjà posté.
                // On garde le message et on signale l'erreur.
                if ($this->isAjax($request)) {
                    return $this->jsonResponse([
                        'id' => $id,
                        'author_id' => $userId,
                        'author_name' => $this->auth->user()?->username ?? 'Inconnu',
                        'content' => $content,
                        'created_at' => date('Y-m-d H:i:s'),
                        'attachment_error' => $e->getMessage(),
                    ]);
                }
            }
        }

        if ($this->isAjax($request)) {
            $user = $this->auth->user();
            return $this->jsonResponse([
                'id' => $id,
                'author_id' => $userId,
                'author_name' => $user?->username ?? 'Inconnu',
                'content' => $content,
                'created_at' => date('Y-m-d H:i:s'),
                'attachment' => $attachmentData,
            ]);
        }

        $this->flash('success', 'Message envoyé.');
        return $this->redirect('/moderation/chat');
    }

    /* ── Servir une image ─────────────────────────────────────────────────── */

    public function show(Request $request): Response
    {
        $filename = (string) $request->route('file');

        try {
            $path = $this->attachments->pathFor($filename);
        } catch (NotFoundException) {
            return new Response('Image introuvable', 404);
        }

        $content = (string) @file_get_contents($path);

        return new Response($content, 200, [
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    /* ── Polling temps réel ───────────────────────────────────────────────── */

    public function poll(Request $request): Response
    {
        $userId = (int) $this->auth->id();
        $lastId = (int) $request->string('after');
        $this->chat->heartbeat($userId);

        $messages = $this->chat->since($lastId);

        // Joindre les pièces jointes aux nouveaux messages.
        $messageIds = array_map(static fn (array $m): int => (int) $m['id'], $messages);
        $attachmentsByMessage = $this->chat->attachmentsForMessages($messageIds);

        foreach ($messages as &$message) {
            $mid = (int) $message['id'];
            $message['attachments'] = $attachmentsByMessage[$mid] ?? [];
        }
        unset($message);

        $online = $this->chat->onlineUsers();
        $typing = array_values(array_filter($online, fn (array $u): bool => $u['is_typing']));

        return $this->jsonResponse([
            'messages' => $messages,
            'online' => $online,
            'typing' => $typing,
            'current_user_id' => $userId,
        ]);
    }

    /* ── Indicateur d'écriture ────────────────────────────────────────────── */

    public function typing(Request $request): Response
    {
        $userId = (int) $this->auth->id();
        $typing = $request->string('typing') === '1';

        $this->chat->setTyping($userId, $typing);

        return $this->jsonResponse(['ok' => true]);
    }

    /* ── Marquer comme lu ─────────────────────────────────────────────────── */

    public function markRead(Request $request): Response
    {
        $userId = (int) $this->auth->id();
        $messageId = (int) $request->string('message_id');

        if ($messageId > 0) {
            $this->chat->markRead($userId, $messageId);
        }

        return $this->jsonResponse(['ok' => true]);
    }

    /* ── Suppression ──────────────────────────────────────────────────────── */

    public function destroy(Request $request): Response
    {
        $messageId = (int) $request->route('id');
        $canDeleteAny = $this->permissions->has((int) $this->auth->id(), 'admin.access');

        if ($this->chat->remove($messageId, (int) $this->auth->id(), $canDeleteAny)) {
            if ($this->isAjax($request)) {
                return $this->jsonResponse(['ok' => true]);
            }
            $this->flash('success', 'Message retiré du fil.');
        }

        return $this->redirect('/moderation/chat');
    }

    /* ── Helpers ──────────────────────────────────────────────────────────── */

    private function isAjax(Request $request): bool
    {
        return $request->header('X-Requested-With') === 'XMLHttpRequest'
            || str_contains((string) $request->header('Accept'), 'application/json');
    }

    private function jsonResponse(array $data, int $status = 200): Response
    {
        return new JsonResponse($data, $status);
    }
}
