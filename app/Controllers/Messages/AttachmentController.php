<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Messages;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Exceptions\UploadException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Security\RateLimiter;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Messages\MessageAttachmentService;
use AtlasTorrent\Services\PermissionService;

/**
 * Pièces jointes des messages privés : dépôt (AJAX) et diffusion.
 *
 * Le dépôt exige la permission de joindre un fichier ; la diffusion ne sert
 * que des fichiers enregistrés en base, jamais un chemin arbitraire.
 */
final class AttachmentController extends Controller
{
    /** Fenêtre de limitation du dépôt, en secondes. */
    private const UPLOAD_WINDOW = 600;

    /** Nombre maximal de dépôts par fenêtre et par compte. */
    private const UPLOAD_MAX = 30;

    public function __construct(
        View $view,
        SessionStore $session,
        private readonly MessageAttachmentService $attachments,
        private readonly AuthService $auth,
        private readonly PermissionService $permissions,
        private readonly RateLimiter $limiter,
    ) {
        parent::__construct($view, $session);
    }

    public function upload(Request $request): Response
    {
        $userId = $this->auth->id();

        if ($userId === null || !$this->permissions->has($userId, 'message.attach')) {
            throw new ForbiddenException();
        }

        $key = 'message-uploads:' . $userId;

        if ($this->limiter->tooManyAttempts($key, self::UPLOAD_MAX)) {
            throw new HttpException(429, 'Trop de dépôts récents. Réessayez dans quelques minutes.');
        }

        $file = $request->file('image');

        if ($file === null) {
            throw new UploadException('Aucune image n’a été envoyée.');
        }

        $stored = $this->attachments->store($userId, $file);
        $this->limiter->hit($key, self::UPLOAD_WINDOW);

        return $this->json($stored);
    }

    /**
     * Diffuse une pièce jointe. Requiert un compte connecté (verrou global).
     */
    public function show(Request $request): Response
    {
        $filename = (string) $request->route('file');
        $path = $this->attachments->pathFor($filename, (int) $this->auth->id());

        if ($path === null) {
            throw new NotFoundException();
        }

        $content = file_get_contents($path);

        if ($content === false) {
            throw new NotFoundException();
        }

        return new Response($content, 200, [
            'Content-Type' => 'image/webp',
            'Content-Length' => (string) strlen($content),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
