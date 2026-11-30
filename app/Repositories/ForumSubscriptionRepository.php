<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Abonnements aux sujets.
 */
final class ForumSubscriptionRepository extends Repository
{
    protected string $table = 'forum_topic_subscriptions';

    public function isSubscribed(int $topicId, int $userId): bool
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `forum_topic_subscriptions`
             WHERE `topic_id` = :topic_id AND `user_id` = :user_id',
            ['topic_id' => $topicId, 'user_id' => $userId],
        ) > 0;
    }

    public function subscribe(int $topicId, int $userId): void
    {
        $this->connection->execute(
            'INSERT IGNORE INTO `forum_topic_subscriptions` (`topic_id`, `user_id`)
             VALUES (:topic_id, :user_id)',
            ['topic_id' => $topicId, 'user_id' => $userId],
        );
    }

    public function unsubscribe(int $topicId, int $userId): void
    {
        $this->connection->execute(
            'DELETE FROM `forum_topic_subscriptions`
             WHERE `topic_id` = :topic_id AND `user_id` = :user_id',
            ['topic_id' => $topicId, 'user_id' => $userId],
        );
    }

    /**
     * Tous les abonnés d'un sujet.
     *
     * @return array<int, int>
     */
    public function subscriberIds(int $topicId): array
    {
        $rows = $this->connection->select(
            'SELECT `user_id` FROM `forum_topic_subscriptions` WHERE `topic_id` = :topic_id',
            ['topic_id' => $topicId],
        );

        return array_map(static fn (array $row): int => (int) $row['user_id'], $rows);
    }
}
