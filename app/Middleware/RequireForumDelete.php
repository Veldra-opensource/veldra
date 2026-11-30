<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission de supprimer un message.
 */
final class RequireForumDelete extends RequirePermission
{
    protected function permission(): string
    {
        return 'forum.delete';
    }
}
