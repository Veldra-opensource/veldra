<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission « user.view_profile ».
 */
final class RequireUserViewProfile extends RequirePermission
{
    protected function permission(): string
    {
        return 'user.view_profile';
    }
}
