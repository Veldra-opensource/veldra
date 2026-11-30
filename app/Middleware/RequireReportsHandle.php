<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige le droit de clore un signalement.
 *
 * Distinct de la consultation : un membre du support peut avoir besoin de voir
 * la file sans pouvoir trancher.
 */
final class RequireReportsHandle extends RequirePermission
{
    protected function permission(): string
    {
        return 'moderation.handle_reports';
    }
}
