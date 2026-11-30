<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la modération du forum (déplacer, fermer, épingler).
 */
final class RequireForumModerate extends RequirePermission
{
    protected function permission(): string
    {
        return 'forum.moderate';
    }
}
