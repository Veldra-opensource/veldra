<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Repositories\ApiTokenRepository;
use SensitiveParameter;

/**
 * Jetons d'API personnels.
 *
 * Permettent à une application externe d'agir au nom d'un membre sans jamais
 * connaître son mot de passe — et de lui retirer cet accès sans rien changer
 * d'autre au compte.
 *
 * L'authentification utilise l'empreinte du jeton. Lorsqu'une clé de chiffrement
 * est configurée, le titulaire peut aussi consulter une copie chiffrée.
 */
final class ApiTokenService
{
    /**
     * Plafond de jetons actifs par compte.
     *
     * Un membre qui en accumule des dizaines ne sait plus lesquels sont
     * légitimes, ce qui est exactement la situation où une fuite passe
     * inaperçue.
     */
    public const MAX_ACTIVE = 10;

    /** Préfixe reconnaissable, pour repérer un jeton égaré dans un fichier. */
    private const PREFIX = 'atlas_';

    public function __construct(
        private readonly ApiTokenRepository $tokens,
        private readonly ?Config $config = null,
    ) {
    }

    /**
     * Crée un jeton et retourne sa valeur en clair.
     *
     * @return array{token: string, prefix: string}
     */
    public function create(int $userId, string $name): array
    {
        $name = trim($name);

        if ($name === '') {
            throw new ForbiddenException('Donnez un nom à ce jeton pour le reconnaître plus tard.');
        }

        if ($this->tokens->countActiveFor($userId) >= self::MAX_ACTIVE) {
            throw new ForbiddenException(
                sprintf('Vous avez déjà %d jetons actifs. Révoquez-en un avant d’en créer un autre.', self::MAX_ACTIVE)
            );
        }

        $token = self::PREFIX . bin2hex(random_bytes(24));
        $prefix = substr($token, 0, 8);

        $ciphertext = $this->encryption()?->encrypt($token);
        $this->tokens->create($userId, mb_substr($name, 0, 60), $this->fingerprint($token), $prefix, $ciphertext);

        return ['token' => $token, 'prefix' => $prefix];
    }

    /**
     * Jetons actifs d'un membre.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeFor(int $userId): array
    {
        $tokens = $this->tokens->activeFor($userId);
        $encryption = $this->encryption();

        foreach ($tokens as &$token) {
            $ciphertext = $token['token_ciphertext'];
            unset($token['token_ciphertext']);
            $token['secret'] = null;
            if ($encryption !== null && is_string($ciphertext)) {
                try {
                    $token['secret'] = $encryption->decrypt($ciphertext);
                } catch (\RuntimeException) {
                    // A rotation of the encryption key does not revoke the token.
                }
            }
        }
        unset($token);

        return $tokens;
    }

    private function encryption(): ?EncryptionService
    {
        if ($this->config === null) {
            return null;
        }

        try {
            return new EncryptionService($this->config);
        } catch (\RuntimeException) {
            return null;
        }
    }

    public function revoke(int $id, int $userId): void
    {
        if (!$this->tokens->revoke($id, $userId)) {
            throw new ForbiddenException('Ce jeton n’existe pas ou ne vous appartient pas.');
        }
    }

    /**
     * Compte associé à un jeton présenté par une application.
     *
     * Retourne null sans distinguer « inconnu » de « révoqué » : la nuance
     * n'apprendrait rien d'utile à un appelant légitime, et guiderait un
     * appelant qui ne l'est pas.
     */
    public function authenticate(#[SensitiveParameter] string $token): ?int
    {
        $token = trim($token);

        if ($token === '' || !str_starts_with($token, self::PREFIX)) {
            return null;
        }

        return $this->tokens->userIdForHash($this->fingerprint($token));
    }

    /**
     * Empreinte d'un jeton.
     *
     * SHA-256 et non Argon2id : l'empreinte doit être retrouvée par index à
     * chaque appel d'API, ce qu'un hachage lent rendrait impraticable. Le
     * compromis tient parce qu'un jeton est un secret long et aléatoire — il
     * n'est pas exposé aux attaques par dictionnaire qui visent les mots de
     * passe choisis par un humain.
     */
    private function fingerprint(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
