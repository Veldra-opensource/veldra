<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Wiki;

/**
 * Résolveurs DNS publics proposés dans le wiki.
 *
 * Les adresses vivent ici plutôt que dans la vue : une IP est une donnée, et
 * une donnée qui change (un résolveur qui migre, un service qui ferme) doit se
 * corriger à un seul endroit. La vue se contente de les afficher.
 *
 * Aucun de ces services n'appartient au site : ce sont des résolveurs publics
 * tiers, cités pour que chacun choisisse en connaissance de cause.
 */
final class DnsCatalog
{
    /**
     * Les résolveurs proposés, dans l'ordre d'affichage.
     *
     * @return list<array{
     *     id: string, name: string, tagline: string, notes: string,
     *     ipv4: list<string>, ipv6: list<string>, doh: string, hostname: string
     * }>
     */
    public static function providers(): array
    {
        return [
            [
                'id' => 'cloudflare',
                'name' => 'Cloudflare',
                'tagline' => 'Le plus rapide dans la plupart des mesures, sans filtrage.',
                'notes' => 'Ne journalise pas les adresses IP des requêtes et purge ses '
                    . 'journaux sous 24 heures. Deux variantes existent : 1.1.1.2 bloque les '
                    . 'domaines malveillants, 1.1.1.3 y ajoute le contenu adulte.',
                'ipv4' => ['1.1.1.1', '1.0.0.1'],
                'ipv6' => ['2606:4700:4700::1111', '2606:4700:4700::1001'],
                'doh' => 'https://cloudflare-dns.com/dns-query',
                'hostname' => 'one.one.one.one',
            ],
            [
                'id' => 'adguard',
                'name' => 'AdGuard DNS',
                'tagline' => 'Bloque publicités et traqueurs au niveau du réseau.',
                'notes' => 'Le filtrage agit sur tout l’appareil, navigateur compris, sans '
                    . 'extension à installer. Il peut casser certains sites qui servent leur '
                    . 'contenu depuis un domaine publicitaire — la variante non filtrante '
                    . '94.140.14.140 sert alors de repli.',
                'ipv4' => ['94.140.14.14', '94.140.15.15'],
                'ipv6' => ['2a10:50c0::ad1:ff', '2a10:50c0::ad2:ff'],
                'doh' => 'https://dns.adguard-dns.com/dns-query',
                'hostname' => 'dns.adguard-dns.com',
            ],
            [
                'id' => 'google',
                'name' => 'Google Public DNS',
                'tagline' => 'Très disponible, très répandu, sans filtrage.',
                'notes' => 'Le plus ancien des grands résolveurs publics, et le plus '
                    . 'universellement joignable. En contrepartie, les requêtes sont '
                    . 'associées à un acteur dont le métier est la donnée : à peser selon '
                    . 'ce que l’on cherche à obtenir.',
                'ipv4' => ['8.8.8.8', '8.8.4.4'],
                'ipv6' => ['2001:4860:4860::8888', '2001:4860:4860::8844'],
                'doh' => 'https://dns.google/dns-query',
                'hostname' => 'dns.google',
            ],
            [
                'id' => 'quad9',
                'name' => 'Quad9',
                'tagline' => 'Fondation suisse à but non lucratif, filtrage sécurité.',
                'notes' => 'Bloque les domaines connus pour héberger des logiciels '
                    . 'malveillants ou du hameçonnage, sans filtrer le reste. Statut '
                    . 'associatif et droit suisse, pour qui la gouvernance du résolveur '
                    . 'compte autant que sa vitesse.',
                'ipv4' => ['9.9.9.9', '149.112.112.112'],
                'ipv6' => ['2620:fe::fe', '2620:fe::9'],
                'doh' => 'https://dns.quad9.net/dns-query',
                'hostname' => 'dns.quad9.net',
            ],
        ];
    }

    /**
     * Un résolveur par son identifiant.
     *
     * @return array<string, mixed>|null
     */
    public static function find(string $id): ?array
    {
        foreach (self::providers() as $provider) {
            if ($provider['id'] === $id) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * Identifiant du résolveur proposé par défaut dans les scripts.
     */
    public static function defaultId(): string
    {
        return 'cloudflare';
    }
}
