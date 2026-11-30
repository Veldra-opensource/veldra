<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Sujets de forum.
 */
final class ForumTopicRepository extends Repository
{
    protected string $table = 'forum_topics';

    /**
     * Sujet avec son forum et sa catégorie (fil d'Ariane, autorisations).
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->connection->selectOne(
            'SELECT t.*, f.`name` AS `forum_name`, f.`slug` AS `forum_slug`,
                    c.`name` AS `category_name`, c.`slug` AS `category_slug`,
                    a.`username` AS `author_name`
             FROM `forum_topics` t
             JOIN `forum_forums` f ON f.`id` = t.`forum_id`
             JOIN `forum_categories` c ON c.`id` = f.`category_id`
             JOIN `users` a ON a.`id` = t.`author_id`
             WHERE t.`id` = :id
             LIMIT 1',
            ['id' => $id],
        );
    }

    /**
     * Liste paginée des sujets d'un forum, épinglés en tête.
     *
     * @return array<int, array<string, mixed>>
     */
    public function paginateByForum(int $forumId, int $limit, int $offset, int $userId = 0): array
    {
        // `has_unread` : un sujet est neuf tant qu'il contient un message plus
        // récent que le pointeur de lecture — absence de pointeur comprise,
        // ce qui couvre les sujets jamais ouverts.
        return $this->connection->select(
            'SELECT t.`id`, t.`title`, t.`is_pinned`, t.`is_locked`, t.`views`,
                    t.`post_count`, t.`created_at`, t.`last_post_at`, t.`last_poster_id`,
                    a.`username` AS `author_name`,
                    u.`username` AS `last_poster_name`,
                    EXISTS (
                        SELECT 1 FROM `forum_posts` p
                        WHERE p.`topic_id` = t.`id`
                          AND p.`id` > COALESCE(r.`last_read_post_id`, 0)
                    ) AS `has_unread`
             FROM `forum_topics` t
             JOIN `users` a ON a.`id` = t.`author_id`
             LEFT JOIN `users` u ON u.`id` = t.`last_poster_id`
             LEFT JOIN `forum_topic_reads` r
                ON r.`topic_id` = t.`id` AND r.`user_id` = :user_id
             WHERE t.`forum_id` = :forum_id
             ORDER BY t.`is_pinned` DESC, t.`last_post_at` DESC
             LIMIT ' . $limit . ' OFFSET ' . max(0, $offset),
            ['forum_id' => $forumId, 'user_id' => $userId],
        );
    }

    public function countByForum(int $forumId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `forum_topics` WHERE `forum_id` = :forum_id',
            ['forum_id' => $forumId],
        );
    }

    public function create(int $forumId, int $authorId, string $title, int $lastPosterId): int
    {
        return $this->insert([
            'forum_id' => $forumId,
            'author_id' => $authorId,
            'title' => $title,
            'last_poster_id' => $lastPosterId,
        ]);
    }

    public function incrementPostCount(int $topicId): void
    {
        $this->connection->execute(
            'UPDATE `forum_topics` SET `post_count` = `post_count` + 1 WHERE `id` = :id',
            ['id' => $topicId],
        );
    }

    public function decrementPostCount(int $topicId): void
    {
        $this->connection->execute(
            'UPDATE `forum_topics`
             SET `post_count` = GREATEST(1, `post_count` - 1)
             WHERE `id` = :id',
            ['id' => $topicId],
        );
    }

    public function incrementViews(int $topicId): void
    {
        $this->connection->execute(
            'UPDATE `forum_topics` SET `views` = `views` + 1 WHERE `id` = :id',
            ['id' => $topicId],
        );
    }

    /**
     * Met à jour le « dernier message » et son auteur.
     */
    public function refreshLastPost(int $topicId, int $posterId): void
    {
        $this->connection->execute(
            'UPDATE `forum_topics`
             SET `last_post_at` = NOW(), `last_poster_id` = :poster
             WHERE `id` = :id',
            ['id' => $topicId, 'poster' => $posterId],
        );
    }

    /**
     * Positionne le « dernier message » à une date précise (recalcul après
     * suppression d'un message).
     */
    public function setLastPost(int $topicId, int $posterId, string $postAt): void
    {
        $this->connection->execute(
            'UPDATE `forum_topics`
             SET `last_post_at` = :post_at, `last_poster_id` = :poster
             WHERE `id` = :id',
            ['id' => $topicId, 'poster' => $posterId, 'post_at' => $postAt],
        );
    }

    /**
     * Reconstruit les données dénormalisées de tous les sujets depuis leurs
     * messages réels : nombre de messages, dernier message et son auteur.
     *
     * Utilisé par la resynchronisation (database/rebuild-counters.php) pour
     * garantir que les compteurs correspondent toujours à la réalité, même
     * après une intervention directe en base.
     *
     * @return int Sujets mis à jour.
     */
    public function rebuildCounters(): int
    {
        return $this->connection->execute(
            'UPDATE `forum_topics` t
             LEFT JOIN (
                 SELECT p.`topic_id`,
                        COUNT(*) AS `post_count`,
                        MAX(p.`created_at`) AS `last_post_at`,
                        SUBSTRING_INDEX(
                            GROUP_CONCAT(p.`author_id` ORDER BY p.`created_at` DESC, p.`id` DESC),
                            \',\',
                            1
                        ) AS `last_poster_id`
                 FROM `forum_posts` p
                 GROUP BY p.`topic_id`
             ) x ON x.`topic_id` = t.`id`
             SET t.`post_count` = COALESCE(x.`post_count`, 1),
                 t.`last_post_at` = COALESCE(x.`last_post_at`, t.`created_at`),
                 t.`last_poster_id` = COALESCE(x.`last_poster_id`, t.`author_id`)',
        );
    }

    /**
     * Désigne (ou retire) la meilleure réponse d'un sujet.
     */
    public function setSolution(int $topicId, ?int $postId): void
    {
        $this->connection->execute(
            'UPDATE `forum_topics` SET `solution_post_id` = :post WHERE `id` = :id',
            ['post' => $postId, 'id' => $topicId],
        );
    }

    public function setPinned(int $topicId, bool $pinned): void
    {
        $this->connection->execute(
            'UPDATE `forum_topics` SET `is_pinned` = :pinned WHERE `id` = :id',
            ['id' => $topicId, 'pinned' => $pinned ? 1 : 0],
        );
    }

    public function setLocked(int $topicId, bool $locked): void
    {
        $this->connection->execute(
            'UPDATE `forum_topics` SET `is_locked` = :locked WHERE `id` = :id',
            ['id' => $topicId, 'locked' => $locked ? 1 : 0],
        );
    }

    public function move(int $topicId, int $forumId): void
    {
        $this->connection->execute(
            'UPDATE `forum_topics` SET `forum_id` = :forum_id WHERE `id` = :id',
            ['id' => $topicId, 'forum_id' => $forumId],
        );
    }

    /**
     * Recherche de sujets : titre ou contenu d'un message.
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(string $pattern, int $limit, int $offset): array
    {
        $like = '%' . addcslashes($pattern, '\\%_') . '%';

        return $this->connection->select(
            'SELECT t.`id`, t.`title`, t.`post_count`, t.`created_at`, t.`last_post_at`,
                    a.`username` AS `author_name`,
                    f.`name` AS `forum_name`, f.`slug` AS `forum_slug`
             FROM `forum_topics` t
             JOIN `users` a ON a.`id` = t.`author_id`
             JOIN `forum_forums` f ON f.`id` = t.`forum_id`
             WHERE t.`title` LIKE :q1
                OR EXISTS (
                    SELECT 1 FROM `forum_posts` p
                    WHERE p.`topic_id` = t.`id` AND p.`content` LIKE :q2
                )
             ORDER BY t.`last_post_at` DESC
             LIMIT ' . $limit . ' OFFSET ' . max(0, $offset),
            ['q1' => $like, 'q2' => $like],
        );
    }

    public function countSearch(string $pattern): int
    {
        $like = '%' . addcslashes($pattern, '\\%_') . '%';

        return (int) $this->connection->scalar(
            'SELECT COUNT(*)
             FROM `forum_topics` t
             WHERE t.`title` LIKE :q1
                OR EXISTS (
                    SELECT 1 FROM `forum_posts` p
                    WHERE p.`topic_id` = t.`id` AND p.`content` LIKE :q2
                )',
            ['q1' => $like, 'q2' => $like],
        );
    }
}
