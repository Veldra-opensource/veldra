<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige le droit de valider une publication en attente.
 */
final class RequireTorrentValidate extends RequirePermission
{
    protected function permission(): string
    {
        return 'torrent.validate';
    }
}
