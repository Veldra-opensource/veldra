<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission "admin.settings".
 */
final class RequireAdminSettings extends RequirePermission
{
    protected function permission(): string
    {
        return 'admin.settings';
    }
}
