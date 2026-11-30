<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Forum;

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
use AtlasTorrent\Services\Forum\ForumAttachmentService;
use AtlasTorrent\Services\PermissionService;

/**
 * Images du forum : dépôt (AJAX) et diffusion.
 *
 * Le dépôt n'est pas réservé à la création de sujet : il sert aussi aux
 * réponses et aux modifications, d'où une permission « écrire » large. La
 * diffusion ne sert que des fichiers enregistrés en base, jamais un chemin
 * arbitraire.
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
        private readonly ForumAttachmentService $attachments,
        private readonly AuthService $auth,
        private readonly PermissionService $permissions,
        private readonly RateLimiter $limiter,
    ) {
        parent::__construct($view, $session);
    }

    public function upload(Request $request): Response
    {
        $userId = $this->auth->id();

        // Il faut au moins pouvoir écrire dans le forum pour déposer une image.
        if ($userId === null || !$this->permissions->hasAny($userId, ['forum.reply', 'forum.create_topic'])) {
            throw new ForbiddenException();
        }

        $key = 'uploads:' . $userId;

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
        $path = $this->attachments->pathFor($filename);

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
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }
}
