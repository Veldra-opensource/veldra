<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Repositories\TorrentRepository;
use AtlasTorrent\Services\Torrent\PublicScrapeService;

/**
 * Releve les compteurs publics (seeders/leechers/completed) des torrents
 * publiés depuis un tracker public, en interrogeant leurs trackers d'origine.
 *
 * Les compteurs publics s'additionnent à ceux du tracker privé à l'affichage :
 * ce sont deux populations distinctes qui se cumulent. Un tracker qui ne
 * répond pas laisse les compteurs précédents intacts — une absence de réponse
 * n'est pas un zéro.
 */
final class PublicScrapeTask implements Task
{
    public function __construct(
        private readonly TorrentRepository $torrents,
        private readonly PublicScrapeService $scraper,
        private readonly ?\AtlasTorrent\Repositories\SettingRepository $settings = null,
    ) {
    }

    public function name(): string
    {
        return 'public-scrape';
    }

    public function interval(): int
    {
        return 15;
    }

    public function run(): string
    {
        // Un lot par passage, les plus anciennement relevés d'abord : la
        // durée d'un passage ne dépend plus de la taille du catalogue, et
        // chaque torrent revient à son tour.
        $taille = max(1, $this->settings?->integer('torrent.scrape_batch', 200) ?? 200);
        $torrents = $this->torrents->publicForScrape($taille);

        if ($torrents === []) {
            return 'Aucun torrent public à relever.';
        }

        $updated = 0;

        foreach ($torrents as $torrent) {
            $stats = $this->scraper->scrape($torrent['info_hash'], $torrent['announce_urls']);

            if ($stats === null) {
                // Aucun tracker n'a répondu : les compteurs restent ceux du
                // dernier relevé réussi — les remettre à zéro ferait passer
                // pour mort un essaim simplement injoignable. Le torrent avance
                // malgré tout dans la file, sinon il bloquerait la rotation.
                $this->torrents->markPublicScraped($torrent['id']);

                continue;
            }

            $this->torrents->updatePublicStats(
                $torrent['id'],
                $stats['seeders'],
                $stats['leechers'],
                $stats['completed'],
            );

            ++$updated;
        }

        return sprintf(
            '%d torrent(s) public(s) relevé(s) sur %d.',
            $updated,
            count($torrents),
        );
    }
}
