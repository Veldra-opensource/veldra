<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la consultation du catalogue de torrents.
 */
final class RequireTorrentView extends RequirePermission
{
    protected function permission(): string
    {
        return 'torrent.view';
    }
}
