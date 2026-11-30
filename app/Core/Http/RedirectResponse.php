<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Http;

/** Redirection HTTP. */
final class RedirectResponse extends Response
{
    public function __construct(string $location, int $status = 302)
    {
        parent::__construct('', $status, ['Location' => $location]);
    }

    public function location(): string
    {
        return $this->headers['location'] ?? '/';
    }
}
