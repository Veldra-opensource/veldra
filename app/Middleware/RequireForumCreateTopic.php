<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission de créer un sujet.
 */
final class RequireForumCreateTopic extends RequirePermission
{
    protected function permission(): string
    {
        return 'forum.create_topic';
    }
}
