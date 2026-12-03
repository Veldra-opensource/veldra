<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Repositories\AppAuthorizationRepository;
use SensitiveParameter;

/**
 * « Se connecter avec Veldra » pour les applications de bureau.
 *
 * Veldra Upload ouvre le site dans son navigateur intégré. Le membre s'y
 * connecte lui-même (l'application ne voit ni son mot de passe ni son code
 * secret), puis accepte sur une page du site de créer un jeton « Publier des
 * torrents ». Le site délivre alors un code à usage unique, que l'application
 * échange contre le jeton.
 *
 * L'échange est protégé par PKCE (RFC 7636, méthode S256) : l'application
 * annonce l'empreinte d'un secret aléatoire au début du parcours et doit
 * présenter ce secret pour échanger le code. Un code intercepté (historique,
 * capture d'écran…) ne sert donc à rien sans lui.
 *
 * Garde-fous : code de 256 bits, usage unique, 2 minutes de validité, un seul
 * code en attente par membre et par application, empreinte seule en base, et
 * le jeton créé ne porte que la portée `upload`.
 */
final class AppAuthorizationService
{
    public const TTL_SECONDS = 120;

    /** Préfixe du code, pour le reconnaître (et le refuser ailleurs). */
    public const PREFIX = 'veldra-app:';

    /**
     * Applications connues : identifiant → nom affiché et portées accordées.
     * Une application inconnue est refusée : la page de consentement ne doit
     * jamais afficher un nom choisi par un tiers.
     */
    public const CLIENTS = [
        'veldra-upload' => [
            'name' => 'Veldra Upload',
            'scopes' => [ApiTokenService::SCOPE_UPLOAD, ApiTokenService::SCOPE_SITE],
        ],
    ];

    public function __construct(
        private readonly AppAuthorizationRepository $codes,
        private readonly ApiTokenService $tokens,
    ) {
    }

    /** Une empreinte S256 : 32 octets en base64url sans remplissage. */
    public static function validChallenge(string $challenge): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge) === 1;
    }

    public static function client(string $client): ?array
    {
        return self::CLIENTS[$client] ?? null;
    }

    /**
     * Empreinte S256 d'un secret PKCE (RFC 7636 §4.2).
     */
    public static function challengeFor(#[SensitiveParameter] string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /**
     * Délivre un code après le consentement du membre.
     */
    public function issue(int $userId, string $client, string $challenge): string
    {
        if (self::client($client) === null || !self::validChallenge($challenge)) {
            throw new ForbiddenException('Demande d’autorisation invalide.');
        }

        $code = self::PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->codes->create($userId, $client, $this->fingerprint($code), $challenge, self::TTL_SECONDS);

        return $code;
    }

    /**
     * Échange un code contre un jeton d'API, en une seule fois.
     *
     * @return array{token: string, user_id: int, scopes: array<int, string>}|null
     *         null si le code ou le secret est faux, expiré ou déjà utilisé.
     *
     * @throws ForbiddenException si le compte a atteint son plafond de jetons.
     */
    public function exchange(
        #[SensitiveParameter] string $code,
        #[SensitiveParameter] string $verifier,
        string $deviceLabel = '',
    ): ?array {
        // RFC 7636 : 43 à 128 caractères non réservés.
        if (!str_starts_with($code, self::PREFIX) || strlen($code) > 128
            || preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier) !== 1) {
            return null;
        }

        $hash = $this->fingerprint($code);
        $pending = $this->codes->pending($hash);

        if ($pending === null || !hash_equals($pending['code_challenge'], self::challengeFor($verifier))) {
            return null;
        }

        $client = self::client($pending['client']);

        if ($client === null || !$this->codes->consume($hash)) {
            return null;
        }

        $label = trim(preg_replace('/[^\p{L}\p{N} ._()-]/u', '', $deviceLabel) ?? '');
        $name = $client['name'] . ($label !== '' ? ' — ' . mb_substr($label, 0, 30) : '');
        $token = $this->tokens->create($pending['user_id'], $name, $client['scopes']);

        return ['token' => $token['token'], 'user_id' => $pending['user_id'], 'scopes' => $token['scopes']];
    }

    private function fingerprint(#[SensitiveParameter] string $code): string
    {
        return hash('sha256', $code);
    }
}
