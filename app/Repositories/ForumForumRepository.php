<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Forums (sous-forums) du forum.
 */
final class ForumForumRepository extends Repository
{
    protected string $table = 'forum_forums';

    /**
     * Forum actif par son slug, avec sa catégorie (fil d'Ariane).
     *
     * @return array<string, mixed>|null
     */
    public function findActiveBySlug(string $slug): ?array
    {
        return $this->connection->selectOne(
            'SELECT f.*, c.`name` AS `category_name`, c.`slug` AS `category_slug`
             FROM `forum_forums` f
             JOIN `forum_categories` c ON c.`id` = f.`category_id`
             WHERE f.`slug` = :slug AND f.`is_active` = 1 AND c.`is_active` = 1
             LIMIT 1',
            ['slug' => $slug],
        );
    }

    /**
     * Compteurs et « dernier message » d'un forum, recalculés depuis les sujets.
     *
     * @return array<string, mixed>|null
     */
    public function refreshCounters(int $forumId): ?array
    {
        return $this->connection->selectOne(
            'SELECT
                f.`id`,
                (SELECT COUNT(*) FROM `forum_topics` t WHERE t.`forum_id` = f.`id`) AS `topic_count`,
                (SELECT COUNT(*) FROM `forum_posts` p JOIN `forum_topics` t ON t.`id` = p.`topic_id`
                    WHERE t.`forum_id` = f.`id`) AS `post_count`,
                (SELECT t2.`id` FROM `forum_topics` t2 WHERE t2.`forum_id` = f.`id`
                    ORDER BY t2.`last_post_at` DESC LIMIT 1) AS `last_topic_id`,
                (SELECT t3.`title` FROM `forum_topics` t3 WHERE t3.`forum_id` = f.`id`
                    ORDER BY t3.`last_post_at` DESC LIMIT 1) AS `last_topic_title`,
                (SELECT MAX(t4.`last_post_at`) FROM `forum_topics` t4
                    WHERE t4.`forum_id` = f.`id`) AS `last_post_at`,
                (SELECT t5.`last_poster_id` FROM `forum_topics` t5 WHERE t5.`forum_id` = f.`id`
                    ORDER BY t5.`last_post_at` DESC LIMIT 1) AS `last_poster_id`
             FROM `forum_forums` f
             WHERE f.`id` = :id
             LIMIT 1',
            ['id' => $forumId],
        );
    }

    public function updateCounters(int $forumId, array $counters): void
    {
        $this->connection->execute(
            'UPDATE `forum_forums`
             SET `topic_count` = :topic_count,
                 `post_count` = :post_count,
                 `last_topic_id` = :last_topic_id,
                 `last_topic_title` = :last_topic_title,
                 `last_post_at` = :last_post_at,
                 `last_poster_id` = :last_poster_id
             WHERE `id` = :id',
            $counters + ['id' => $forumId],
        );
    }
}
