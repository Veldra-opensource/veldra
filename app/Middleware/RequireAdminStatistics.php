<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige l'accès aux statistiques du site.
 */
final class RequireAdminStatistics extends RequirePermission
{
    protected function permission(): string
    {
        return 'admin.statistics';
    }
}
