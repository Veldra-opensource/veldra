<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission "admin.announcements".
 */
final class RequireAdminAnnouncements extends RequirePermission
{
    protected function permission(): string
    {
        return 'admin.announcements';
    }
}
