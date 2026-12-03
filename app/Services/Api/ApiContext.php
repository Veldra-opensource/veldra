<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Api;

use LogicException;

/**
 * Compte authentifié par jeton pour la requête en cours.
 *
 * `Request` ne porte pas de sac d'attributs, et un contrôleur d'API n'a pas à
 * relire l'en-tête ni à refaire l'authentification que le middleware vient de
 * faire. Ce porteur, résolu une fois par requête, transporte le résultat de
 * l'un à l'autre.
 *
 * Chaque requête PHP part d'un conteneur neuf : l'instance ne survit pas à la
 * réponse, et ne peut donc pas fuiter d'un appelant vers un autre.
 */
final class ApiContext
{
    private ?int $userId = null;

    /** @var array<int, string> */
    private array $scopes = [];

    /** Session mobile présentée, quand la requête vient de l'application. */
    private ?int $mobileSessionId = null;

    /** La session mobile a-t-elle ressaisi le code secret récemment ? */
    private bool $mobileElevated = false;

    /**
     * @param array<int, string> $scopes Portées accordées au jeton présenté.
     */
    public function bind(int $userId, array $scopes = []): void
    {
        $this->userId = $userId;
        $this->scopes = array_values($scopes);
    }

    /**
     * Lie la requête à une session de l'application mobile.
     */
    public function bindMobileSession(int $userId, int $sessionId, string $scope, bool $elevated = false): void
    {
        $this->bind($userId, [$scope]);
        $this->mobileSessionId = $sessionId;
        $this->mobileElevated = $elevated;
    }

    public function mobileElevated(): bool
    {
        return $this->userId !== null && $this->mobileSessionId !== null && $this->mobileElevated;
    }

    public function mobileSessionId(): ?int
    {
        return $this->userId === null ? null : $this->mobileSessionId;
    }

    /**
     * Portées du jeton présenté.
     *
     * @return array<int, string>
     */
    public function scopes(): array
    {
        return $this->userId === null ? [] : $this->scopes;
    }

    /**
     * Le jeton présenté porte-t-il cette portée ?
     */
    public function hasScope(string $scope): bool
    {
        return $this->userId !== null && in_array($scope, $this->scopes, true);
    }

    /**
     * Identifiant du compte, ou null hors d'une requête authentifiée.
     */
    public function userId(): ?int
    {
        return $this->userId;
    }

    /**
     * Identifiant du compte, en supposant l'authentification faite.
     *
     * À n'appeler que derrière le middleware de jeton : sans lui, l'absence de
     * compte est un défaut de câblage, pas un cas à gérer.
     */
    public function requireUserId(): int
    {
        return $this->userId ?? throw new LogicException(
            'Aucun compte authentifié : la route doit passer par AuthenticateApiToken.',
        );
    }
}
