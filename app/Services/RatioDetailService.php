<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Models\User;
use AtlasTorrent\Repositories\TorrentRepository;
use AtlasTorrent\Repositories\UploadCreditRepository;

/**
 * Page « détail du ratio » : ce que chaque torrent a rapporté au membre.
 *
 * Les contributions par torrent (upload, download, temps de seed, premières et
 * dernières activités) viennent du tracker via l'API interne ; les titres sont
 * joints côté web depuis le catalogue. Aucune donnée comportementale : des
 * compteurs agrégés, autorisés par la règle Zero Log (CLAUDE.md).
 */
final class RatioDetailService
{
    public function __construct(
        private readonly TrackerClient $tracker,
        private readonly TorrentRepository $torrents,
        private readonly ?UploadCreditRepository $credits = null,
    ) {
    }

    /**
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     totals: array{uploaded: int, downloaded: int, seedtime_seconds: int},
     *     creditedUpload: int,
     *     ratio: float|null,
     * }
     */
    public function forUser(int $userId, int $creditedUpload = 0): array
    {
        $stats = $this->tracker->userTorrentStats($userId);

        $totals = ['uploaded' => 0, 'downloaded' => 0, 'seedtime_seconds' => 0];
        $rows = [];

        if ($stats !== []) {
            $summaries = $this->torrents->summariesByIds(array_keys($stats));

            foreach ($stats as $torrentId => $stat) {
                $totals['uploaded'] += $stat['uploaded'];
                $totals['downloaded'] += $stat['downloaded'];
                $totals['seedtime_seconds'] += $stat['seedtime_seconds'];

                $summary = $summaries[$torrentId] ?? null;

                $rows[] = [
                    'torrent_id' => $torrentId,
                    'title' => $summary !== null ? $summary['title'] : 'Torrent #' . $torrentId,
                    'category_name' => $summary['category_name'] ?? '',
                    'category_slug' => $summary['category_slug'] ?? '',
                    'active' => $summary !== null,
                    'uploaded' => $stat['uploaded'],
                    'downloaded' => $stat['downloaded'],
                    'ratio' => $stat['uploaded'] + $stat['downloaded'] > 0
                        ? round(User::ratioOf($stat['uploaded'], $stat['downloaded']), 2)
                        : null,
                    'seedtime_seconds' => $stat['seedtime_seconds'],
                    'first_seen_at' => $stat['first_seen_at'],
                    'last_seen_at' => $stat['last_seen_at'],
                ];
            }

            usort(
                $rows,
                static fn (array $a, array $b): int => ($b['uploaded'] ?? 0) <=> ($a['uploaded'] ?? 0),
            );
        }

        $totalDownloaded = $totals['downloaded'];
        $sent = $totals['uploaded'] + $creditedUpload;
        $ratio = $sent + $totalDownloaded > 0
            ? round(User::ratioOf($sent, $totalDownloaded), 2)
            : null;

        return [
            'rows' => $rows,
            'history' => $this->history($userId, $rows),
            'totals' => $totals,
            'creditedUpload' => $creditedUpload,
            'ratio' => $ratio,
        ];
    }

    /**
     * Tout ce qui a fait bouger le ratio, du plus récent au plus ancien :
     * torrents (envoyé et reçu) et upload crédité (départ, boutique). Chaque
     * ligne porte son effet propre sur le ratio, en solde de 10 Gio.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function history(int $userId, array $rows): array
    {
        $entries = [];

        foreach ($rows as $row) {
            $entries[] = [
                'kind' => 'torrent',
                'date' => $row['last_seen_at'],
                'since' => $row['first_seen_at'],
                'label' => $row['title'],
                'meta' => $row['category_name'],
                'link' => $row['active'] ? '/torrents/' . $row['torrent_id'] : null,
                'sent' => (int) $row['uploaded'],
                'received' => (int) $row['downloaded'],
                'seedtime_seconds' => (int) $row['seedtime_seconds'],
                'effect' => User::ratioOf((int) $row['uploaded'], (int) $row['downloaded']),
            ];
        }

        foreach ($this->credits?->forUser($userId) ?? [] as $credit) {
            $kind = match ($credit['source']) {
                UploadCreditRepository::SOURCE_SHOP => 'shop',
                UploadCreditRepository::SOURCE_MOBILE_WHEEL => 'wheel',
                default => 'signup',
            };

            $entries[] = [
                'kind' => $kind,
                'date' => $credit['created_at'],
                'since' => null,
                'label' => match ($kind) {
                    'shop' => 'Achat en boutique',
                    'wheel' => 'Roue de la fortune',
                    default => 'Crédit de bienvenue',
                },
                'meta' => match (true) {
                    $kind === 'shop' && $credit['points'] !== null => number_format($credit['points'], 0, ',', ' ') . ' points convertis',
                    $kind === 'wheel' => 'gagné dans l’application mobile',
                    default => 'offert à l’inscription',
                },
                'link' => null,
                'sent' => $credit['bytes'],
                'received' => 0,
                'seedtime_seconds' => 0,
                'effect' => User::ratioOf($credit['bytes'], 0),
            ];
        }

        usort($entries, static fn (array $a, array $b): int => strcmp((string) $b['date'], (string) $a['date']));

        return $entries;
    }
}
