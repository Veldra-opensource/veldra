<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Config;

/**
 * Adresse publique du site, telle que les membres doivent la voir.
 *
 * Toute URL montrée ou envoyée à l'extérieur (flux RSS, Torznab, exemples du
 * wiki, retour de paiement) passe par ici, et n'est jamais une adresse IP :
 * l'IP du serveur ne doit apparaître nulle part. Si `APP_URL` en contient une
 * (configuration locale), le nom d'hôte de la requête prend le relais —
 * fiable ici parce que le proxy ne laisse passer que les noms configurés et
 * refuse l'accès direct à l'IP.
 */
final class PublicUrl
{
    public function __construct(private readonly Config $config)
    {
    }

    public function base(): string
    {
        $configuree = rtrim((string) $this->config->get('app.url', ''), '/');

        if ($configuree !== '' && !self::isIp((string) parse_url($configuree, PHP_URL_HOST))) {
            return $configuree;
        }

        $hote = self::requestHost();

        return $hote !== null ? 'https://' . $hote : $configuree;
    }

    /**
     * Nom d'hôte de la requête en cours, s'il s'agit d'un vrai nom de domaine.
     */
    private static function requestHost(): ?string
    {
        $hote = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $sansPort = (string) preg_replace('/:\d+$/', '', $hote);

        if (preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $sansPort) !== 1) {
            return null;
        }

        return $sansPort;
    }

    private static function isIp(string $hote): bool
    {
        return filter_var(trim($hote, '[]'), FILTER_VALIDATE_IP) !== false;
    }
}
