<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige le droit d'envoyer des invitations.
 */
final class RequireUserInvite extends RequirePermission
{
    protected function permission(): string
    {
        return 'user.invite';
    }
}
