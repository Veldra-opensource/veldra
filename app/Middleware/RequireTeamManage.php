<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la création et la gestion des teams (réservées au staff).
 */
final class RequireTeamManage extends RequirePermission
{
    protected function permission(): string
    {
        return 'team.manage';
    }
}
