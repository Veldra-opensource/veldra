<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission « user.edit_own ».
 */
final class RequireUserEditOwn extends RequirePermission
{
    protected function permission(): string
    {
        return 'user.edit_own';
    }
}
