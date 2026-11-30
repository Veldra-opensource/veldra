<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission "moderation.warn".
 */
final class RequireModerationWarn extends RequirePermission
{
    protected function permission(): string
    {
        return 'moderation.warn';
    }
}
