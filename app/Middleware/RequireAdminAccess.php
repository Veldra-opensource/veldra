<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission "admin.access".
 */
final class RequireAdminAccess extends RequirePermission
{
    protected function permission(): string
    {
        return 'admin.access';
    }
}
