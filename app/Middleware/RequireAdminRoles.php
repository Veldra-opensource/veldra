<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission « admin.roles ».
 */
final class RequireAdminRoles extends RequirePermission
{
    protected function permission(): string
    {
        return 'admin.roles';
    }
}
