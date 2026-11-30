<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Exceptions;

use Throwable;

/** Route existante, mais verbe HTTP non autorisé. */
final class MethodNotAllowedException extends HttpException
{
    /**
     * @param array<int, string> $allowed
     */
    public function __construct(array $allowed, ?Throwable $previous = null)
    {
        parent::__construct(
            405,
            'Méthode non autorisée.',
            ['Allow' => implode(', ', $allowed)],
            $previous
        );
    }
}
