<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige `admin.catalog` : gestion du catalogue (catégories, attributs,
 * badges). Re-vérification du code secret comprise (préfixe `admin.`).
 */
final class RequireAdminCatalog extends RequirePermission
{
    protected function permission(): string
    {
        return 'admin.catalog';
    }
}
