<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Torrent;

use AtlasTorrent\Repositories\TorrentPublishRepository;
use AtlasTorrent\Repositories\TorrentRepository;
use AtlasTorrent\Services\TrackerClient;

/**
 * Actualise les compteurs d'essaim d'une publication au moment où elle naît.
 *
 * Deux populations distinctes, deux relevés :
 *  - les pairs du tracker du site — compteurs privés `seeders`/`leechers`/
 *    `times_completed` — lus via l'API interne (TorrentRepository::updateTrackerStats) ;
 *  - les pairs des trackers d'origine — compteurs publics `public_*` — lus par
 *    un scrape, uniquement si la publication a été importée d'un tracker public.
 *
 * Appelé à la publication (directe ou en attente) et à la mise en ligne : la
 * fiche doit montrer dès le premier instant les seedeurs réels, qu'ils
 * viennent du site ou des trackers d'origine.
 *
 * Best effort, comme tout appel réseau du site : une panne du tracker ou d'un
 * tracker d'origine ne doit jamais faire échouer une publication. Et jamais de
 * zéros en lieu d'une absence de réponse : on n'écrit que ce qu'on a lu.
 */
final class SwarmRefreshService
{
    public function __construct(
        private readonly TorrentPublishRepository $publications,
        private readonly TorrentRepository $torrents,
        private readonly TrackerClient $tracker,
        private readonly PublicScrapeService $scraper,
    ) {
    }

    /**
     * Relève les compteurs d'une publication, privés et publics.
     *
     * Ne lance jamais : les relevés sont best effort, une erreur réseau ne
     * doit pas faire échouer la publication qui vient d'avoir lieu.
     */
    public function refreshForTorrent(int $torrentId): void
    {
        $torrent = $this->publications->find($torrentId);

        if ($torrent === null) {
            return;
        }

        $this->refreshPrivate($torrentId);
        $this->refreshPublic((int) ($torrent['id'] ?? $torrentId), $torrent);
    }

    /**
     * Compteurs privés : la copie locale suit les valeurs du tracker interne.
     */
    private function refreshPrivate(int $torrentId): void
    {
        if (!$this->tracker->isConfigured()) {
            return;
        }

        try {
            $stats = $this->tracker->torrentStats([$torrentId]);
        } catch (\Throwable) {
            return;
        }

        if (!isset($stats[$torrentId])) {
            return;
        }

        $this->torrents->updateTrackerStats(
            $torrentId,
            (int) $stats[$torrentId]['seeders'],
            (int) $stats[$torrentId]['leechers'],
            (int) $stats[$torrentId]['completed'],
        );
    }

    /**
     * Compteurs publics : un scrape des trackers d'origine, si le torrent en a.
     *
     * @param array<string, mixed> $torrent
     */
    private function refreshPublic(int $id, array $torrent): void
    {
        if ((int) ($torrent['is_public'] ?? 0) !== 1) {
            return;
        }

        $urls = json_decode((string) ($torrent['announce_urls'] ?? '[]'), true);

        if (!is_array($urls)) {
            return;
        }

        $urls = array_values(array_filter(
            $urls,
            static fn (mixed $url): bool => is_string($url) && $url !== '',
        ));

        if ($urls === []) {
            return;
        }

        try {
            $stats = $this->scraper->scrape((string) $torrent['info_hash'], $urls);
        } catch (\Throwable) {
            return;
        }

        if ($stats === null) {
            return;
        }

        $this->torrents->updatePublicStats(
            $id,
            (int) $stats['seeders'],
            (int) $stats['leechers'],
            (int) $stats['completed'],
        );
    }
}
