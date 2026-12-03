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

    /**
     * Portée qui autorise la publication de torrents (`POST /api/v1/torrents`).
     *
     * Lire le catalogue ne demande aucune portée. Publier engage le compte :
     * le membre doit l'accorder explicitement, jeton par jeton.
     */
    public const SCOPE_UPLOAD = 'upload';

    /**
     * Portée qui permet à Veldra Upload d'ouvrir une session du site dans son
     * navigateur intégré (POST /api/v1/application/session-site).
     *
     * Une session du site donne plus de droits que le jeton lui-même : elle
     * n'est jamais accordée sans que le membre l'ait choisi, jeton par jeton.
     */
    public const SCOPE_SITE = 'site';

    /** Portées connues, avec leur libellé pour la page des réglages. */
    public const SCOPES = [
        self::SCOPE_UPLOAD => 'Publier des torrents',
        self::SCOPE_SITE => 'Ouvrir le site dans Veldra Upload',
    ];

    public function __construct(
        private readonly ApiTokenRepository $tokens,
        private readonly ?Config $config = null,
    ) {
    }

    /**
     * Crée un jeton et retourne sa valeur en clair.
     *
     * Une portée inconnue est ignorée plutôt que refusée : elle ne peut
     * provenir que d'un formulaire forgé, et l'ignorer n'accorde rien.
     *
     * @param array<int, string> $scopes
     * @return array{token: string, prefix: string, scopes: array<int, string>}
     */
    public function create(int $userId, string $name, array $scopes = []): array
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

        $scopes = self::normalizeScopes($scopes);

        $ciphertext = $this->encryption()?->encrypt($token);
        $this->tokens->create(
            $userId,
            mb_substr($name, 0, 60),
            $this->fingerprint($token),
            $prefix,
            $ciphertext,
            implode(',', $scopes),
        );

        return ['token' => $token, 'prefix' => $prefix, 'scopes' => $scopes];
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
            $token['scopes'] = self::normalizeScopes(explode(',', (string) ($token['scopes'] ?? '')));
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

    /**
     * Accorde ou retire une portée à un jeton existant.
     *
     * Évite d'avoir à recréer un jeton — et à le reconfigurer dans chaque
     * application — pour lui donner le droit de publier.
     */
    public function setScope(int $id, int $userId, string $scope, bool $granted): void
    {
        if (!array_key_exists($scope, self::SCOPES)) {
            throw new ForbiddenException('Portée inconnue.');
        }

        $actuelles = [];
        foreach ($this->tokens->activeFor($userId) as $token) {
            if ((int) $token['id'] === $id) {
                $actuelles = explode(',', (string) ($token['scopes'] ?? ''));
            }
        }

        $voulues = $granted ? [...$actuelles, $scope] : array_diff($actuelles, [$scope]);

        if (!$this->tokens->updateScopes($id, $userId, implode(',', self::normalizeScopes($voulues)))) {
            throw new ForbiddenException('Ce jeton n’existe pas ou ne vous appartient pas.');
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
        return $this->resolve($token)['user_id'] ?? null;
    }

    /**
     * Compte et portées associés à un jeton présenté par une application.
     *
     * @return array{user_id: int, scopes: array<int, string>}|null
     */
    public function resolve(#[SensitiveParameter] string $token): ?array
    {
        $token = trim($token);

        if ($token === '' || !str_starts_with($token, self::PREFIX)) {
            return null;
        }

        $row = $this->tokens->activeByHash($this->fingerprint($token));

        if ($row === null) {
            return null;
        }

        return [
            'user_id' => $row['user_id'],
            'scopes' => self::normalizeScopes(explode(',', $row['scopes'])),
        ];
    }

    /**
     * Ne garde que les portées connues, sans doublon, dans un ordre stable.
     *
     * @param array<int|string, mixed> $scopes
     * @return array<int, string>
     */
    private static function normalizeScopes(array $scopes): array
    {
        $scopes = array_map(static fn (mixed $scope): string => is_string($scope) ? trim($scope) : '', $scopes);

        return array_values(array_filter(
            array_keys(self::SCOPES),
            static fn (string $known): bool => in_array($known, $scopes, true),
        ));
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
