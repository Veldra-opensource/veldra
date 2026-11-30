<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige l'accès à la file des signalements.
 */
final class RequireReportsView extends RequirePermission
{
    protected function permission(): string
    {
        return 'moderation.view_reports';
    }
}
