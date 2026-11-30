<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission "moderation.events".
 */
final class RequireModerationEvents extends RequirePermission
{
    protected function permission(): string
    {
        return 'moderation.events';
    }
}
