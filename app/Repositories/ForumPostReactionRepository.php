<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Réactions aux messages.
 *
 * Trois types indépendants (like, helpful, thanks). Le compteur
 * `like_count` du message est le total, tous types confondus ; le détail par
 * type est compté à la demande (countsForPosts). Compteur et réputation sont
 * ajustés dans la même transaction que l'insertion / la suppression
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

    /** L'utilisateur a-t-il encore une réaction, quelle qu'elle soit, sur ce message ? */
    public function hasAny(int $postId, int $userId): bool
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `forum_post_reactions`
             WHERE `post_id` = :post_id AND `user_id` = :user_id',
            ['post_id' => $postId, 'user_id' => $userId],
        ) > 0;
    }

    /**
     * Réactions de l'utilisateur courant sur une liste de messages.
     *
     * Les types sont indépendants : un même message peut porter à la fois
     * « J'aime », « Utile » et « Merci » du même membre.
     *
     * @param array<int, int> $postIds
     * @return array<string, list<string>> post_id => réactions posées
     */
    public function mineForPosts(array $postIds, int $userId): array
    {
        if ($postIds === []) {
            return [];
        }

        [$placeholders, $params] = $this->inClause($postIds);

        $rows = $this->connection->select(
            'SELECT `post_id`, `reaction` FROM `forum_post_reactions`
             WHERE `user_id` = :user_id AND `post_id` IN (' . $placeholders . ')',
            ['user_id' => $userId] + $params,
        );

        $mine = [];

        foreach ($rows as $row) {
            $mine[(string) $row['post_id']][] = (string) $row['reaction'];
        }

        return $mine;
    }

    /**
     * Nombre de réactions de chaque type sur une liste de messages.
     *
     * Compté sur les réactions elles-mêmes plutôt que stocké : un compteur par
     * type ne pourrait pas dériver de la réalité.
     *
     * @param array<int, int> $postIds
     * @return array<string, array<string, int>> post_id => (réaction => nombre)
     */
    public function countsForPosts(array $postIds): array
    {
        if ($postIds === []) {
            return [];
        }

        [$placeholders, $params] = $this->inClause($postIds);

        $rows = $this->connection->select(
            'SELECT `post_id`, `reaction`, COUNT(*) AS `total` FROM `forum_post_reactions`
             WHERE `post_id` IN (' . $placeholders . ')
             GROUP BY `post_id`, `reaction`',
            $params,
        );

        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row['post_id']][(string) $row['reaction']] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * Marqueurs nommés d'une clause IN : seuls les noms des marqueurs sont
     * assemblés, les valeurs restent liées.
     *
     * @param array<int, int> $postIds
     * @return array{0: string, 1: array<string, string>}
     */
    private function inClause(array $postIds): array
    {
        $params = [];

        foreach (array_values($postIds) as $i => $postId) {
            $params['post_' . $i] = (string) $postId;
        }

        return [
            implode(', ', array_map(static fn (string $name): string => ':' . $name, array_keys($params))),
            $params,
        ];
    }

    public function adjustLikeCount(int $postId, int $delta): void
    {
        $this->connection->execute(
            'UPDATE `forum_posts` SET `like_count` = GREATEST(0, `like_count` + :delta) WHERE `id` = :id',
            ['delta' => $delta, 'id' => $postId],
        );
    }
}
