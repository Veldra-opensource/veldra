<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Mobile;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Services\Api\ApiContext;
use AtlasTorrent\Services\PermissionService;

/**
 * Droits des routes de l'application mobile.
 *
 * Sur le site, les middlewares `Require*` lisent le compte dans la session du
 * navigateur. L'application n'en a pas : ce garde fait la même vérification à
 * partir du compte porté par le jeton mobile, avec les mêmes permissions.
 */
final class MobileGuard
{
    public function __construct(
        private readonly ApiContext $context,
        private readonly PermissionService $permissions,
    ) {
    }

    /**
     * Compte du jeton, s'il détient la permission ; refus sinon.
     *
     * @throws ForbiddenException
     */
    public function require(string $permission): int
    {
        $userId = $this->context->requireUserId();

        if (!$this->permissions->has($userId, $permission)) {
            throw new ForbiddenException('Votre grade ne permet pas cette action.');
        }

        return $userId;
    }

    public function can(string $permission): bool
    {
        return $this->permissions->has($this->context->requireUserId(), $permission);
    }

    public function userId(): int
    {
        return $this->context->requireUserId();
    }
}
