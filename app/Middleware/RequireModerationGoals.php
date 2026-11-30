<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission "moderation.goals".
 */
final class RequireModerationGoals extends RequirePermission
{
    protected function permission(): string
    {
        return 'moderation.goals';
    }
}
