<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission "moderation.notes".
 */
final class RequireModerationNotes extends RequirePermission
{
    protected function permission(): string
    {
        return 'moderation.notes';
    }
}
