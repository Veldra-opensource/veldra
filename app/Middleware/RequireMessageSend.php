<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

/**
 * Exige la permission d'envoyer des messages privés.
 */
final class RequireMessageSend extends RequirePermission
{
    protected function permission(): string
    {
        return 'message.send';
    }
}
