<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff\Console;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Security\Hash;
use AtlasTorrent\Core\Security\RateLimiter;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Models\User;
use AtlasTorrent\Repositories\RoleRepository;
use AtlasTorrent\Repositories\UserCredentialRepository;
use SensitiveParameter;

/**
 * Garde de la console du propriétaire.
 *
 * Trois verrous successifs, tous côté serveur : la console doit être allumée
 * dans le .env, le compte doit avoir le rôle propriétaire comme rôle principal
 * (un rôle secondaire, éventuellement temporaire, ne suffit pas), et le mot de
 * passe doit avoir été ressaisi depuis moins d'un quart d'heure. Une session
 * volée ne donne donc pas la console : il faut aussi le mot de passe.
 */
final class OwnerConsoleGate
{
    /** Durée d'ouverture après la saisie du mot de passe. */
    public const UNLOCK_TTL_SECONDS = 900;

    private const SESSION_KEY = 'owner_console_unlocked_at';
    private const OWNER_ROLE = 'owner';
    private const MAX_ATTEMPTS = 5;
    private const ATTEMPT_WINDOW_SECONDS = 900;

    public function __construct(
        private readonly Config $config,
        private readonly RoleRepository $roles,
        private readonly UserCredentialRepository $credentials,
        private readonly Hash $hash,
        private readonly SessionStore $session,
        private readonly RateLimiter $limiter,
    ) {
    }

    public function enabled(): bool
    {
        return $this->config->get('console.enabled', false) === true;
    }

    public function isOwner(?User $user): bool
    {
        if ($user === null || $user->isPreview) {
            return false;
        }

        return ($this->roles->find($user->primaryRoleId)['name'] ?? null) === self::OWNER_ROLE;
    }

    /** Console visible et utilisable pour ce compte (hors mot de passe). */
    public function allows(?User $user): bool
    {
        return $this->enabled() && $this->isOwner($user);
    }

    public function isUnlocked(): bool
    {
        $at = $this->session->get(self::SESSION_KEY);

        return is_int($at) && $at > time() - self::UNLOCK_TTL_SECONDS;
    }

    /** Secondes restantes avant le reverrouillage. */
    public function remainingSeconds(): int
    {
        $at = $this->session->get(self::SESSION_KEY);

        return is_int($at) ? max(0, $at + self::UNLOCK_TTL_SECONDS - time()) : 0;
    }

    /**
     * Ouvre la console si le mot de passe est le bon.
     *
     * @throws ForbiddenException Après trop d'essais manqués.
     */
    public function unlock(int $userId, #[SensitiveParameter] string $password): bool
    {
        $key = 'owner-console:' . $userId;

        if ($this->limiter->tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw new ForbiddenException('Trop d’essais. Réessayez dans un quart d’heure.');
        }

        $credentials = $this->credentials->findCredentialsById($userId);

        if ($credentials === null || !$this->hash->verify($password, $credentials['password_hash'])) {
            $this->limiter->hit($key, self::ATTEMPT_WINDOW_SECONDS);

            return false;
        }

        $this->limiter->clear($key);
        $this->session->regenerate();
        $this->session->put(self::SESSION_KEY, time());

        return true;
    }

    public function lock(): void
    {
        $this->session->forget(self::SESSION_KEY);
    }
}
