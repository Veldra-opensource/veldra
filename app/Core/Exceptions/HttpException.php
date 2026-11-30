<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Exception portant un statut HTTP.
 *
 * Le message est destiné à l'utilisateur : il ne doit jamais contenir de chemin
 * serveur, de requête SQL ni d'information interne (SECURITY.md).
 */
class HttpException extends RuntimeException
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private readonly int $status,
        string $message = '',
        private readonly array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    public function status(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }
}
