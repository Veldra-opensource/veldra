<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission « user.restrict ».
 */
final class RequireUserRestrict extends RequirePermission
{
    protected function permission(): string
    {
        return 'user.restrict';
    }
}
