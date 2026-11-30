<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission « staff.chat » (messagerie interne du staff).
 */
final class RequireStaffChat extends RequirePermission
{
    protected function permission(): string
    {
        return 'staff.chat';
    }
}
