<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige le commentaire sur les torrents.
 */
final class RequireTorrentComment extends RequirePermission
{
    protected function permission(): string
    {
        return 'torrent.comment';
    }
}
