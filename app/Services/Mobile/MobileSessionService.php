<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Mobile;

use AtlasTorrent\Repositories\MobileSessionRepository;
use AtlasTorrent\Repositories\SettingRepository;
use SensitiveParameter;

/**
 * Sessions de l'application mobile.
 *
 * Un téléphone ne garde pas de cookie de navigateur : après la connexion à
 * trois facteurs, il reçoit un jeton qu'il présente dans `Authorization`.
 *
 * Ce jeton est distinct des jetons d'API personnels : il porte la portée
 * `mobile`, la seule qui ouvre le chat, le forum ou les jeux. Un jeton
 * personnel donné à un outil tiers ne peut donc jamais parler dans le chat ni
 * jouer au nom du membre.
 */
final class MobileSessionService
{
    /** Portée accordée à une session mobile, et à elle seule. */
    public const SCOPE = 'mobile';

    /** Appareils connectés en même temps : au-delà, le plus ancien est déconnecté. */
    public const MAX_ACTIVE = 5;

    /** Préfixe reconnaissable, pour repérer un jeton égaré dans un fichier. */
    private const PREFIX = 'veldra_m_';

    /**
     * Durée d'une vérification du code secret pour l'administration mobile.
     *
     * 15 minutes, contre 12 heures sur le site : un téléphone déverrouillé se
     * perd ou se prête plus facilement qu'un ordinateur.
     */
    public const ELEVATION_SECONDS = 900;

    public function __construct(
        private readonly MobileSessionRepository $sessions,
        private readonly SettingRepository $settings,
    ) {
    }

    public function enabled(): bool
    {
        return $this->settings->boolean('mobile.enabled', true);
    }

    /**
     * Ouvre une session et retourne le jeton en clair — la seule fois où il
     * existe en clair côté serveur.
     *
     * @return array{token: string, expires_at: string}
     */
    public function open(int $userId, string $deviceName): array
    {
        while ($this->sessions->countActiveFor($userId) >= self::MAX_ACTIVE) {
            $this->sessions->revokeOldestFor($userId);
        }

        $token = self::PREFIX . bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + $this->lifetimeSeconds());

        $this->sessions->create($userId, $this->deviceName($deviceName), $this->fingerprint($token), $expiresAt);

        return ['token' => $token, 'expires_at' => $expiresAt];
    }

    /**
     * Session correspondant à un jeton présenté, ou null.
     *
     * « Inconnu », « expiré » et « révoqué » ne sont pas distingués : la nuance
     * n'aiderait qu'un appelant illégitime.
     *
     * @return array{id: int, user_id: int, elevated: bool}|null
     */
    public function resolve(#[SensitiveParameter] string $token): ?array
    {
        $token = trim($token);

        if (!str_starts_with($token, self::PREFIX) || strlen($token) > 128) {
            return null;
        }

        return $this->sessions->activeByHash($this->fingerprint($token));
    }

    /**
     * Autorise l'administration depuis cette session pendant ELEVATION_SECONDS.
     *
     * @return string Fin de l'autorisation (AAAA-MM-JJ HH:MM:SS).
     */
    public function elevate(int $sessionId, int $userId): string
    {
        $until = date('Y-m-d H:i:s', time() + self::ELEVATION_SECONDS);
        $this->sessions->elevate($sessionId, $userId, $until);

        return $until;
    }

    public function dropElevation(int $sessionId, int $userId): void
    {
        $this->sessions->dropElevation($sessionId, $userId);
    }

    public function close(int $sessionId, int $userId): void
    {
        $this->sessions->revoke($sessionId, $userId);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function activeFor(int $userId): array
    {
        return $this->sessions->activeFor($userId);
    }

    public function closeAll(int $userId): int
    {
        return $this->sessions->revokeAllFor($userId);
    }

    public function lifetimeSeconds(): int
    {
        $days = $this->settings->integer('mobile.session_days', 30);

        return max(1, min(365, $days)) * 86400;
    }

    /**
     * Nom d'appareil affiché au membre ; jamais un identifiant matériel.
     */
    private function deviceName(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name));

        return $name === '' ? 'Application mobile' : mb_substr($name, 0, 60);
    }

    /**
     * SHA-256 suffit : le jeton est long et aléatoire, il n'est pas exposé aux
     * attaques par dictionnaire, et doit être retrouvé par index à chaque appel.
     */
    private function fingerprint(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
