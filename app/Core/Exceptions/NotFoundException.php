<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Exceptions;

use Throwable;

/** Ressource ou route inexistante. */
final class NotFoundException extends HttpException
{
    public function __construct(string $message = 'Page introuvable.', ?Throwable $previous = null)
    {
        parent::__construct(404, $message, [], $previous);
    }
}
