<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

/**
 * Compteurs d'essaim : synchronisation du tracker et relevé public.
 *
 * Consommé par `TorrentRepository`, qui fournit les clauses partagées
 * (`searchClause()`, `listSelect()`, `listQuery()`…) et la connexion.
 */
trait TorrentStats
{
    /**
     * Met à jour les compteurs agrégés depuis le tracker (jamais des zéros
     * quand un torrent était connu : le tracker est la source, pas le web).
     */
    public function updateTrackerStats(int $id, int $seeders, int $leechers, int $completed): void
    {
        $this->connection->execute(
            'UPDATE `torrents`
             SET `seeders` = :seeders, `leechers` = :leechers,
                 `times_completed` = :completed
             WHERE `id` = :id',
            ['seeders' => $seeders, 'leechers' => $leechers, 'completed' => $completed, 'id' => $id],
        );
    }
    /**
     * Torrents publics en ligne, dans la forme attendue par le service de scrape.
     *
     * @return list<array{id: int, info_hash: string, announce_urls: list<string>}>
     */
    public function publicForScrape(int $limit = 200): array
    {
        // Les plus anciennement relevés d'abord, jamais relevés en tête. Le
        // tri par identifiant faisait toujours recommencer par les mêmes : au
        // delà de ce qu'un passage pouvait traiter, la fin du catalogue
        // n'était jamais atteinte et restait à zéro seedeur pour toujours.
        $rows = $this->connection->select(
            "SELECT `id`, `info_hash`, `announce_urls`
             FROM `torrents`
             WHERE `status` = 'active' AND `is_public` = 1 AND `announce_urls` IS NOT NULL
             ORDER BY `public_scraped_at` IS NOT NULL, `public_scraped_at`, `id`
             LIMIT " . max(1, $limit),
        );

        $torrents = [];

        foreach ($rows as $row) {
            $decoded = json_decode((string) $row['announce_urls'], true);

            if (!is_array($decoded)) {
                continue;
            }

            $urls = array_values(array_filter(
                $decoded,
                static fn (mixed $url): bool => is_string($url) && $url !== '',
            ));

            if ($urls === []) {
                continue;
            }

            $torrents[] = [
                'id' => (int) $row['id'],
                'info_hash' => (string) $row['info_hash'],
                'announce_urls' => array_map('strval', $urls),
            ];
        }

        return $torrents;
    }
    /**
     * Met à jour les compteurs publics d'un torrent, relevés par le scrape des
     * trackers publics. Jamais des zéros en lieu d'une absence de réponse : la
     * tâche n'écrit que ce qu'elle a réellement obtenu.
     */
    public function updatePublicStats(int $id, int $seeders, int $leechers, int $completed): void
    {
        $this->connection->execute(
            'UPDATE `torrents`
             SET `public_seeders` = :seeders, `public_leechers` = :leechers,
                 `public_completed` = :completed, `public_scraped_at` = NOW()
             WHERE `id` = :id',
            ['seeders' => $seeders, 'leechers' => $leechers, 'completed' => $completed, 'id' => $id],
        );
    }
    /**
     * Note qu'un torrent vient d'être interrogé, sans toucher aux compteurs.
     *
     * Un torrent dont aucun tracker n'a répondu doit malgré tout avancer dans
     * la file : sans cela, il serait repris à chaque passage et bloquerait la
     * rotation derrière lui. Ses compteurs, eux, restent ceux du dernier
     * relevé réussi — les écraser par des zéros ferait passer pour mort un
     * essaim simplement injoignable.
     */
    public function markPublicScraped(int $id): void
    {
        $this->connection->execute(
            'UPDATE `torrents` SET `public_scraped_at` = NOW() WHERE `id` = :id',
            ['id' => $id],
        );
    }
}
