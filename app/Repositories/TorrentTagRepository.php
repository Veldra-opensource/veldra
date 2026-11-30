<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Tags de torrents (libellés de contenu : « 4K », « VOSTFR », « FLAC »…).
 */
final class TorrentTagRepository extends Repository
{
    protected string $table = 'torrent_tags';

    /**
     * Tags d'un torrent, par slug (pour des liens d'URL stables).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForTorrent(int $torrentId): array
    {
        return $this->connection->select(
            'SELECT tg.`id`, tg.`name`, tg.`slug`
             FROM `torrent_tags` tg
             JOIN `torrent_tag_torrent` tt ON tt.`tag_id` = tg.`id`
             WHERE tt.`torrent_id` = :torrent_id
             ORDER BY tg.`name`',
            ['torrent_id' => $torrentId],
        );
    }

    /**
     * Tous les tags du catalogue, pour le formulaire de recherche avancée.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listAll(): array
    {
        return $this->connection->select(
            'SELECT `id`, `name`, `slug` FROM `torrent_tags` ORDER BY `name`',
        );
    }
}
