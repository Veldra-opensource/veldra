<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Réactions aux messages.
 *
 * Chaque réaction positive apporte un point de réputation à l'auteur du
 * message. Le compteur `like_count` du message et la réputation de l'auteur
 * sont ajustés dans la même transaction que l'insertion / la suppression
 * (ForumEngagementService).
 */
final class ForumPostReactionRepository extends Repository
{
    protected string $table = 'forum_post_reactions';

    public function has(int $postId, int $userId, string $reaction): bool
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `forum_post_reactions`
             WHERE `post_id` = :post_id AND `user_id` = :user_id AND `reaction` = :reaction',
            ['post_id' => $postId, 'user_id' => $userId, 'reaction' => $reaction],
        ) > 0;
    }

    public function add(int $postId, int $userId, string $reaction): void
    {
        $this->connection->execute(
            'INSERT INTO `forum_post_reactions` (`post_id`, `user_id`, `reaction`)
             VALUES (:post_id, :user_id, :reaction)',
            ['post_id' => $postId, 'user_id' => $userId, 'reaction' => $reaction],
        );
    }

    public function remove(int $postId, int $userId, string $reaction): void
    {
        $this->connection->execute(
            'DELETE FROM `forum_post_reactions`
             WHERE `post_id` = :post_id AND `user_id` = :user_id AND `reaction` = :reaction',
            ['post_id' => $postId, 'user_id' => $userId, 'reaction' => $reaction],
        );
    }

    /**
     * Réactions de l'utilisateur courant sur une liste de messages.
     *
     * @param array<int, int> $postIds
     * @return array<string, string> post_id => réaction
     */
    public function mineForPosts(array $postIds, int $userId): array
    {
        if ($postIds === []) {
            return [];
        }

        $rows = $this->connection->select(
            'SELECT `post_id`, `reaction` FROM `forum_post_reactions`
             WHERE `user_id` = :user_id AND `post_id` IN (' . implode(', ', array_map(
                static fn (int $i): string => ':post_' . $i,
                array_keys($postIds),
            )) . ')',
            ['user_id' => $userId] + array_combine(
                array_map(static fn (int $i): string => 'post_' . $i, array_keys($postIds)),
                array_map('strval', $postIds),
            ),
        );

        $mine = [];

        foreach ($rows as $row) {
            $mine[(string) $row['post_id']] = (string) $row['reaction'];
        }

        return $mine;
    }

    public function adjustLikeCount(int $postId, int $delta): void
    {
        $this->connection->execute(
            'UPDATE `forum_posts` SET `like_count` = GREATEST(0, `like_count` + :delta) WHERE `id` = :id',
            ['delta' => $delta, 'id' => $postId],
        );
    }
}
