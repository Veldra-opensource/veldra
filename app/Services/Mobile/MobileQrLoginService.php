<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Mobile;

use AtlasTorrent\Repositories\MobileQrLoginRepository;
use SensitiveParameter;

/**
 * Connexion de l'application mobile par QR code.
 *
 * Le membre, déjà connecté au site, confirme son code secret et obtient un
 * QR code. L'application le scanne et reçoit une session mobile, sans que le
 * mot de passe ne soit retapé sur le téléphone.
 *
 * Garde-fous : code aléatoire de 256 bits, usage unique, 2 minutes de
 * validité, un seul code actif par membre, empreinte seule en base.
 */
final class MobileQrLoginService
{
    /** Préfixe du contenu du QR code, pour que l'application le reconnaisse. */
    public const PREFIX = 'veldra-qr:';

    public const TTL_SECONDS = 120;

    public function __construct(private readonly MobileQrLoginRepository $codes)
    {
    }

    /**
     * Nouveau code, valable TTL_SECONDS ; le précédent est annulé.
     */
    public function issue(int $userId): string
    {
        $code = self::PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->codes->create($userId, $this->fingerprint($code), self::TTL_SECONDS);

        return $code;
    }

    /**
     * Compte auquel le code donnerait accès, sans le consommer (pour que
     * l'application fasse confirmer le pseudo).
     */
    public function peek(#[SensitiveParameter] string $code): ?int
    {
        return $this->valid($code) ? $this->codes->pendingUser($this->fingerprint($code)) : null;
    }

    public function consume(#[SensitiveParameter] string $code): ?int
    {
        return $this->valid($code) ? $this->codes->consume($this->fingerprint($code)) : null;
    }

    private function valid(string $code): bool
    {
        return str_starts_with($code, self::PREFIX) && strlen($code) <= 128;
    }

    private function fingerprint(#[SensitiveParameter] string $code): string
    {
        return hash('sha256', $code);
    }
}
