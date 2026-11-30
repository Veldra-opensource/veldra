<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Favoris de torrents.
 *
 * Un torrent est favori ou non pour un membre : la paire est la clé, aucune
 * ligne en double possible. Les compteurs agrégés par utilisateur sont
 * autorisés (ni historique ni donnée comportementale).
 */
final class TorrentFavoriteRepository extends Repository
{
    protected string $table = 'torrent_favorites';

    public function isFavorite(int $userId, int $torrentId): bool
    {
        return $this->count(['user_id' => $userId, 'torrent_id' => $torrentId]) > 0;
    }

    public function toggle(int $userId, int $torrentId): bool
    {
        if ($this->isFavorite($userId, $torrentId)) {
            $this->deleteWhere($userId, $torrentId);

            return false;
        }

        $this->insert(['user_id' => $userId, 'torrent_id' => $torrentId]);

        return true;
    }

    /**
     * Identifiants des torrents favoris d'un membre, pour marquer le catalogue.
     *
     * @return list<int>
     */
    public function idsForUser(int $userId): array
    {
        $rows = $this->connection->select(
            'SELECT `torrent_id` FROM `torrent_favorites`
             WHERE `user_id` = :user_id ORDER BY `torrent_id`',
            ['user_id' => $userId],
        );

        return array_map(static fn (array $row): int => (int) $row['torrent_id'], $rows);
    }

    private function deleteWhere(int $userId, int $torrentId): void
    {
        $this->connection->execute(
            'DELETE FROM `torrent_favorites` WHERE `user_id` = :user_id AND `torrent_id` = :torrent_id',
            ['user_id' => $userId, 'torrent_id' => $torrentId],
        );
    }

    /**
     * Membres ayant mis ce torrent en favori.
     *
     * Le pendant de `idsForUser()` : on part du torrent pour retrouver les
     * comptes, et non l'inverse. Sert à prévenir ceux que la disparition d'un
     * essaim concerne — eux seuls détiennent peut-être encore le fichier.
     *
     * @return list<int>
     */
    public function usersFollowing(int $torrentId): array
    {
        $rows = $this->connection->select(
            'SELECT `user_id` FROM `torrent_favorites` WHERE `torrent_id` = :id',
            ['id' => $torrentId],
        );

        return array_map(static fn (array $row): int => (int) $row['user_id'], $rows);
    }
}
