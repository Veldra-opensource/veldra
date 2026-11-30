<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Http;

/**
 * Adresse réelle du visiteur derrière les reverse proxys.
 *
 * Derrière Cloudflare et le proxy local, toutes les connexions arrivent de
 * l'adresse du proxy : sans cette résolution, tous les visiteurs partagent le
 * même compteur de tentatives et un seul suffit à bloquer tout le monde.
 *
 * Les en-têtes de proxy sont falsifiables par le client : ils ne sont lus que
 * si la connexion vient d'un proxy de confiance (configuration
 * `security.trusted_proxies`). `X-Forwarded-For` est parcouru de droite à
 * gauche — chaque proxy ajoute à droite l'adresse qui l'a contacté — et la
 * première adresse qui n'est pas un proxy de confiance est retenue : ce
 * qu'un client a pu glisser à gauche de la chaîne n'est jamais atteint.
 * `CF-Connecting-IP` ne sert qu'à défaut, quand toute la chaîne est de
 * confiance ou absente.
 */
final class ClientIp
{
    /**
     * Plages de Cloudflare (https://www.cloudflare.com/ips/), à vérifier une
     * fois par an : une plage manquante ferait retenir l'adresse d'un nœud
     * Cloudflare au lieu de celle du visiteur.
     */
    public const CLOUDFLARE_RANGES = [
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    /**
     * @param list<string> $trustedProxies Adresses ou plages CIDR (IPv4/IPv6).
     */
    public static function resolve(
        ?string $remoteAddr,
        ?string $forwardedFor,
        ?string $cfConnectingIp,
        array $trustedProxies,
    ): ?string {
        if ($remoteAddr === null || $trustedProxies === [] || !self::inRanges($remoteAddr, $trustedProxies)) {
            return $remoteAddr;
        }

        $chaine = array_reverse(array_map('trim', explode(',', (string) $forwardedFor)));

        foreach ($chaine as $adresse) {
            if ($adresse === '') {
                continue;
            }

            // Entrée illisible : la suite de la chaîne n'est plus fiable.
            if (filter_var($adresse, FILTER_VALIDATE_IP) === false) {
                break;
            }

            if (!self::inRanges($adresse, $trustedProxies)) {
                return $adresse;
            }
        }

        $cf = trim((string) $cfConnectingIp);

        return filter_var($cf, FILTER_VALIDATE_IP) !== false ? $cf : $remoteAddr;
    }

    /**
     * @param list<string> $ranges
     */
    public static function inRanges(string $ip, array $ranges): bool
    {
        $binaire = @inet_pton($ip);

        if ($binaire === false) {
            return false;
        }

        foreach ($ranges as $range) {
            if (self::inRange($binaire, $range)) {
                return true;
            }
        }

        return false;
    }

    private static function inRange(string $ip, string $range): bool
    {
        [$reseau, $longueur] = array_pad(explode('/', trim($range), 2), 2, null);
        $base = @inet_pton((string) $reseau);

        // IPv4 et IPv6 ne se comparent pas entre eux.
        if ($base === false || strlen($base) !== strlen($ip)) {
            return false;
        }

        $bits = $longueur === null ? strlen($base) * 8 : max(0, min(strlen($base) * 8, (int) $longueur));
        $octets = intdiv($bits, 8);

        if ($octets > 0 && strncmp($ip, $base, $octets) !== 0) {
            return false;
        }

        $reste = $bits % 8;

        if ($reste === 0) {
            return true;
        }

        $masque = (0xFF << (8 - $reste)) & 0xFF;

        return (ord($ip[$octets]) & $masque) === (ord($base[$octets]) & $masque);
    }
}
