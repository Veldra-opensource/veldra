<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige le téléchargement de torrents.
 */
final class RequireTorrentDownload extends RequirePermission
{
    protected function permission(): string
    {
        return 'torrent.download';
    }
}
