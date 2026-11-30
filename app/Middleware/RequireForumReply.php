<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission de répondre à un sujet.
 */
final class RequireForumReply extends RequirePermission
{
    protected function permission(): string
    {
        return 'forum.reply';
    }
}
