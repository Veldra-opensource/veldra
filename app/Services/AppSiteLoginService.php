<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Repositories\AppSiteLoginRepository;
use SensitiveParameter;

/**
 * Ouverture du site dans Veldra Upload, à partir de son jeton.
 *
 * 1. Veldra Upload, connecté par un jeton portant `site`, demande un code
 *    (POST /api/v1/application/session-site, en-tête Authorization) ;
 * 2. il le présente aussitôt à son navigateur intégré par
 *    POST /application/ouvrir-session, avec l'en-tête `X-Veldra-Upload`.
 *
 * Un formulaire d'un autre site ne peut ni poser cet en-tête, ni obtenir de
 * code : personne ne peut forcer un navigateur à ouvrir la session d'un
 * autre compte. Le code est aléatoire (256 bits), sert une fois, expire en
 * 60 secondes, et seule son empreinte est stockée.
 */
final class AppSiteLoginService
{
    public const TTL_SECONDS = 60;

    public const PREFIX = 'veldra-site:';

    /** En-tête exigé à l'ouverture : impossible à poser depuis un formulaire. */
    public const HEADER = 'X-Veldra-Upload';

    public function __construct(private readonly AppSiteLoginRepository $codes)
    {
    }

    public function issue(int $userId): string
    {
        $code = self::PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->codes->create($userId, hash('sha256', $code), self::TTL_SECONDS);

        return $code;
    }

    public function consume(#[SensitiveParameter] string $code): ?int
    {
        if (!str_starts_with($code, self::PREFIX) || strlen($code) > 128) {
            return null;
        }

        return $this->codes->consume(hash('sha256', $code));
    }
}
