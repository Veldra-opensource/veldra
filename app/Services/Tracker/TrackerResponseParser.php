<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Tracker;

/**
 * Décode et normalise les réponses JSON de lecture de l'API interne du
 * tracker (statistiques d'essaim, de comptes, pairs anonymisés).
 *
 * Ne fait confiance à aucune forme : tout champ absent ou mal typé retombe
 * sur zéro ou une chaîne vide, toute ligne invalide est ignorée.
 */
final class TrackerResponseParser
{
    /**
     * @return array<string, mixed>
     */
    public function object(string $body): array
    {
        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<int, array{seeders: int, leechers: int, completed: int}>
     */
    public function torrentStats(string $body): array
    {
        $stats = [];

        foreach ($this->keyed($body, 'torrents') as $tid => $row) {
            $stats[$tid] = [
                'seeders'   => (int) ($row['seeders'] ?? 0),
                'leechers'  => (int) ($row['leechers'] ?? 0),
                'completed' => (int) ($row['completed'] ?? 0),
            ];
        }

        return $stats;
    }

    /**
     * @return array<int, array{uploaded: int, downloaded: int, seedtime_seconds: int, rare_seedtime_seconds: int}>
     */
    public function userStats(string $body): array
    {
        $stats = [];

        foreach ($this->keyed($body, 'users') as $uid => $row) {
            $stats[$uid] = [
                'uploaded'         => (int) ($row['uploaded'] ?? 0),
                'downloaded'       => (int) ($row['downloaded'] ?? 0),
                'seedtime_seconds' => (int) ($row['seedtime_seconds'] ?? 0),
                'rare_seedtime_seconds' => (int) ($row['rare_seedtime_seconds'] ?? 0),
            ];
        }

        return $stats;
    }

    /**
     * @return array<int, array{uploaded: int, downloaded: int, seedtime_seconds: int, first_seen_at: string, last_seen_at: string}>
     */
    public function userTorrentStats(string $body): array
    {
        $stats = [];

        foreach ($this->keyed($body, 'torrents') as $tid => $row) {
            $stats[$tid] = [
                'uploaded'         => (int) ($row['uploaded'] ?? 0),
                'downloaded'       => (int) ($row['downloaded'] ?? 0),
                'seedtime_seconds' => (int) ($row['seedtime_seconds'] ?? 0),
                'first_seen_at'    => (string) ($row['first_seen_at'] ?? ''),
                'last_seen_at'     => (string) ($row['last_seen_at'] ?? ''),
            ];
        }

        return $stats;
    }

    /**
     * Essaim anonymisé d'un torrent, ou null si la réponse n'a pas la forme
     * attendue.
     *
     * @return array{torrent: array{seeders: int, leechers: int, peers: int}, peers: list<array{is_seeder: bool, uploaded: int, downloaded: int, left: int, active: bool, last_seen_at: string}>}|null
     */
    public function torrentPeers(string $body): ?array
    {
        $decoded = json_decode($body, true);

        if (!is_array($decoded)
            || !is_array($decoded['torrent'] ?? null)
            || !is_array($decoded['peers'] ?? null)
        ) {
            return null;
        }

        $peers = [];

        foreach ($decoded['peers'] as $row) {
            if (!is_array($row)) {
                continue;
            }

            $peers[] = [
                'is_seeder'    => (bool) ($row['is_seeder'] ?? false),
                'uploaded'     => (int) ($row['uploaded'] ?? 0),
                'downloaded'   => (int) ($row['downloaded'] ?? 0),
                'left'         => (int) ($row['left'] ?? 0),
                'active'       => (bool) ($row['active'] ?? false),
                'last_seen_at' => (string) ($row['last_seen_at'] ?? ''),
            ];
        }

        return [
            'torrent' => [
                'seeders'  => (int) ($decoded['torrent']['seeders'] ?? 0),
                'leechers' => (int) ($decoded['torrent']['leechers'] ?? 0),
                'peers'    => (int) ($decoded['torrent']['peers'] ?? count($peers)),
            ],
            'peers' => $peers,
        ];
    }

    /**
     * Lignes d'une enveloppe `{clé: {id: {...}}}`, indexées par identifiant
     * positif ; les entrées invalides sont écartées.
     *
     * @return array<int, array<string, mixed>>
     */
    private function keyed(string $body, string $key): array
    {
        $decoded = json_decode($body, true);
        $rows = is_array($decoded) && is_array($decoded[$key] ?? null) ? $decoded[$key] : [];
        $out = [];

        foreach ($rows as $id => $row) {
            $intId = (int) $id;

            if ($intId > 0 && is_array($row)) {
                $out[$intId] = $row;
            }
        }

        return $out;
    }
}
