<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Torrent;

use AtlasTorrent\Core\Config;

/**
 * URLs d'announce d'un membre.
 *
 * Plusieurs URLs permettent au client de basculer sur une autre instance si
 * l'une tombe (TRACKER_ENGINE.md : failover). La clé identifie le compte au
 * tracker, elle est donc portée par l'URL elle-même.
 *
 * Réunies ici parce qu'elles servent à deux endroits : le fichier .torrent
 * généré au téléchargement, et la page de réglages où le membre les recopie
 * dans son client.
 */
final class AnnounceUrlBuilder
{
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @return array<int, string>
     */
    public function forPasskey(string $passkey): array
    {
        $urls = array_filter(
            array_map('strval', (array) $this->config->get('tracker.announce_urls', [])),
            static fn (string $url): bool => $url !== '',
        );

        return array_values(array_map(
            static fn (string $url): string => rtrim($url, '/') . '/' . $passkey,
            $urls,
        ));
    }

    /** Le tracker est-il configuré ? */
    public function isConfigured(): bool
    {
        return $this->forPasskey('x') !== [];
    }
}
