<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Http;

/**
 * Réponse JSON.
 *
 * Les erreurs SQL, chemins serveur et informations internes ne doivent jamais
 * transiter par une charge utile JSON (SECURITY.md) : c'est à l'appelant de
 * filtrer ce qu'il passe ici.
 */
final class JsonResponse extends Response
{
    private const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    public function __construct(mixed $data = null, int $status = 200, array $headers = [])
    {
        parent::__construct(
            json_encode($data, self::FLAGS),
            $status,
            $headers + ['Content-Type' => 'application/json; charset=UTF-8'],
        );
    }

    /**
     * @param array<string, array<int, string>> $errors
     */
    public static function validationFailed(array $errors): self
    {
        return new self(['message' => 'Les données envoyées sont invalides.', 'errors' => $errors], 422);
    }
}
