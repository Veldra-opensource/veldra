<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission « user.manage_roles ».
 */
final class RequireUserManageRoles extends RequirePermission
{
    protected function permission(): string
    {
        return 'user.manage_roles';
    }
}
