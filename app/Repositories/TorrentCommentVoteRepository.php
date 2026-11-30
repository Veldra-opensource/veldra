<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Votes « Utile » des commentaires de torrents.
 *
 * Un membre ne vote qu'une fois par commentaire (clé d'unicité). Le compteur
 * `vote_count` du commentaire et le vote lui-même sont modifiés dans la même
 * transaction (TorrentActionService).
 */
final class TorrentCommentVoteRepository extends Repository
{
    protected string $table = 'torrent_comment_votes';

    public function has(int $commentId, int $userId): bool
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `torrent_comment_votes`
             WHERE `comment_id` = :comment_id AND `user_id` = :user_id',
            ['comment_id' => $commentId, 'user_id' => $userId],
        ) > 0;
    }

    public function add(int $commentId, int $userId): void
    {
        $this->connection->execute(
            'INSERT INTO `torrent_comment_votes` (`comment_id`, `user_id`)
             VALUES (:comment_id, :user_id)',
            ['comment_id' => $commentId, 'user_id' => $userId],
        );
    }

    public function remove(int $commentId, int $userId): void
    {
        $this->connection->execute(
            'DELETE FROM `torrent_comment_votes`
             WHERE `comment_id` = :comment_id AND `user_id` = :user_id',
            ['comment_id' => $commentId, 'user_id' => $userId],
        );
    }

    /**
     * Commentaires votés par l'utilisateur courant.
     *
     * @param array<int, int> $commentIds
     * @return array<string, true> comment_id => true
     */
    public function mineForComments(array $commentIds, int $userId): array
    {
        if ($commentIds === []) {
            return [];
        }

        $rows = $this->connection->select(
            'SELECT `comment_id` FROM `torrent_comment_votes`
             WHERE `user_id` = :user_id AND `comment_id` IN (' . implode(', ', array_map(
                static fn (int $i): string => ':comment_' . $i,
                array_keys($commentIds),
            )) . ')',
            ['user_id' => $userId] + array_combine(
                array_map(static fn (int $i): string => 'comment_' . $i, array_keys($commentIds)),
                array_map('strval', $commentIds),
            ),
        );

        $mine = [];

        foreach ($rows as $row) {
            $mine[(string) $row['comment_id']] = true;
        }

        return $mine;
    }

    public function adjustVoteCount(int $commentId, int $delta): void
    {
        $this->connection->execute(
            'UPDATE `torrent_comments` SET `vote_count` = GREATEST(0, `vote_count` + :delta)
             WHERE `id` = :id',
            ['delta' => $delta, 'id' => $commentId],
        );
    }

    public function countForComment(int $commentId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `torrent_comment_votes` WHERE `comment_id` = :comment_id',
            ['comment_id' => $commentId],
        );
    }
}
