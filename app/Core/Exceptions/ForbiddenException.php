<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Exceptions;

use Throwable;

/** Utilisateur authentifié mais dépourvu de la permission requise. */
final class ForbiddenException extends HttpException
{
    public function __construct(
        string $message = 'Accès refusé.',
        private readonly bool $hideStatus = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct(403, $message, [], $previous);
    }

    public function hideStatus(): bool
    {
        return $this->hideStatus;
    }
}
