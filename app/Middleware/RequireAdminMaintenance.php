<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission "admin.maintenance".
 */
final class RequireAdminMaintenance extends RequirePermission
{
    protected function permission(): string
    {
        return 'admin.maintenance';
    }
}
