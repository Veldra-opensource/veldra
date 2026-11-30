<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Exceptions;

use Throwable;

/** Quota de tentatives dépassé (protection brute force, SECURITY.md). */
final class TooManyRequestsException extends HttpException
{
    public function __construct(int $retryAfter, ?Throwable $previous = null)
    {
        parent::__construct(
            429,
            'Trop de tentatives. Réessayez plus tard.',
            ['Retry-After' => (string) $retryAfter],
            $previous
        );
    }
}
