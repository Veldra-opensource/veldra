<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Exceptions;

use Throwable;

/** Échec de la validation serveur d'une requête. */
final class ValidationException extends HttpException
{
    /**
     * @param array<string, array<int, string>> $errors
     */
    public function __construct(
        private readonly array $errors,
        string $message = 'Les données envoyées sont invalides.',
        ?Throwable $previous = null,
    ) {
        parent::__construct(422, $message, [], $previous);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
