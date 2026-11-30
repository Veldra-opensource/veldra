<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la consultation des teams.
 */
final class RequireTeamView extends RequirePermission
{
    protected function permission(): string
    {
        return 'team.view';
    }
}
