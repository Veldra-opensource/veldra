<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la consultation du forum.
 */
final class RequireForumView extends RequirePermission
{
    protected function permission(): string
    {
        return 'forum.view';
    }
}
