<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Fichiers d'un torrent.
 *
 * L'arborescence est plate : chaque ligne est un chemin relatif et sa taille.
 */
final class TorrentFileRepository extends Repository
{
    protected string $table = 'torrent_files';

    /**
     * Fichiers d'un torrent, dans l'ordre d'origine.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForTorrent(int $torrentId): array
    {
        return $this->connection->select(
            'SELECT `path`, `size_bytes`, `is_padding`
             FROM `torrent_files`
             WHERE `torrent_id` = :torrent_id
             ORDER BY `position`',
            ['torrent_id' => $torrentId],
        );
    }
}
