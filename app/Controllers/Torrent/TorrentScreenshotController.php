<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Torrent;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\Torrent\TorrentScreenshotService;

/**
 * Diffusion des captures d'écran des torrents.
 *
 * Ne sert que des fichiers enregistrés en base (nom 32 hex + .webp) : aucun
 * chemin arbitraire, aucune traversée (SECURITY.md).
 */
final class TorrentScreenshotController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly TorrentScreenshotService $screenshots,
    ) {
        parent::__construct($view, $session);
    }

    public function show(Request $request): Response
    {
        $filename = (string) $request->route('file');
        $path = $this->screenshots->pathFor($filename);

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
