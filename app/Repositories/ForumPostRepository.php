<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Messages de forum.
 */
final class ForumPostRepository extends Repository
{
    protected string $table = 'forum_posts';

    /**
     * Messages d'un sujet, paginés dans l'ordre chronologique.
     *
     * Chaque ligne porte l'auteur, son rôle (badge) et le nom du dernier
     * éditeur — l'affichage n'a alors plus rien à joindre.
     *
     * @return array<int, array<string, mixed>>
     */
    public function paginateByTopic(int $topicId, int $limit, int $offset): array
    {
        return $this->connection->select(
            'SELECT p.`id`, p.`topic_id`, p.`author_id`, p.`content`, p.`content_rendered`,
                    p.`is_first`, p.`is_edited`, p.`edited_at`, p.`edited_by_id`,
                    p.`like_count`, p.`created_at`,
                    u.`username` AS `author_name`, u.`avatar_path` AS `author_avatar`,
                    u.`level` AS `author_level`, u.`reputation` AS `author_reputation`,
                    r.`display_name` AS `author_role_label`, r.`color` AS `author_role_color`,
                    e.`username` AS `edited_by_name`
             FROM `forum_posts` p
             JOIN `users` u ON u.`id` = p.`author_id`
             LEFT JOIN `roles` r ON r.`id` = u.`primary_role_id`
             LEFT JOIN `users` e ON e.`id` = p.`edited_by_id`
             WHERE p.`topic_id` = :topic_id
             ORDER BY p.`created_at` ASC
             LIMIT ' . $limit . ' OFFSET ' . max(0, $offset),
            ['topic_id' => $topicId],
        );
    }

    /** Nombre de messages écrits par un membre, tous sujets confondus. */
    public function countByAuthor(int $authorId): int
    {
        return $this->count(['author_id' => $authorId]);
    }

    /**
     * Dernières interventions d'un membre, pour son profil.
     *
     * Le sujet accompagne le message : une réponse sans son fil ne dit rien de
     * ce à quoi le membre a participé.
     *
     * @return array<int, array<string, mixed>>
     */
    public function latestByAuthor(int $authorId, int $limit): array
    {
        return $this->connection->select(
            'SELECT p.`id`, p.`created_at`, p.`topic_id`,
                    t.`title` AS `topic_title`,
                    f.`name` AS `forum_name`
             FROM `forum_posts` p
             JOIN `forum_topics` t ON t.`id` = p.`topic_id`
             JOIN `forum_forums` f ON f.`id` = t.`forum_id`
             WHERE p.`author_id` = :author_id
             ORDER BY p.`created_at` DESC, p.`id` DESC
             LIMIT ' . max(1, $limit),
            ['author_id' => $authorId],
        );
    }

    /**
     * Derniers messages du forum après `$afterId`, sans ceux de `$excludeUserId`.
     *
     * @return array<int, array<string, mixed>>
     */
    public function latestAfter(int $afterId, int $excludeUserId, int $limit): array
    {
        return $this->connection->select(
            'SELECT p.`id`, p.`topic_id`, p.`is_first`, p.`created_at`, t.`title` AS `topic_title`,
                    f.`name` AS `forum_name`, u.`username` AS `author_name`
             FROM `forum_posts` p
             JOIN `forum_topics` t ON t.`id` = p.`topic_id`
             JOIN `forum_forums` f ON f.`id` = t.`forum_id`
             JOIN `users` u ON u.`id` = p.`author_id`
             WHERE p.`id` > :after AND p.`author_id` <> :me AND f.`is_active` = 1
             ORDER BY p.`id` DESC
             LIMIT ' . max(1, $limit),
            ['after' => $afterId, 'me' => $excludeUserId],
        );
    }

    public function latestId(): int
    {
        return (int) $this->connection->scalar('SELECT COALESCE(MAX(`id`), 0) FROM `forum_posts`');
    }

    public function countByTopic(int $topicId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `forum_posts` WHERE `topic_id` = :topic_id',
            ['topic_id' => $topicId],
        );
    }

    public function findById(int $id): ?array
    {
        return $this->connection->selectOne(
            'SELECT * FROM `forum_posts` WHERE `id` = :id LIMIT 1',
            ['id' => $id],
        );
    }

    public function create(
        int $topicId,
        int $authorId,
        string $content,
        string $rendered,
        bool $isFirst = false,
    ): int {
        return $this->insert([
            'topic_id' => $topicId,
            'author_id' => $authorId,
            'content' => $content,
            'content_rendered' => $rendered,
            'is_first' => $isFirst ? 1 : 0,
        ]);
    }

    public function updateContent(int $postId, string $content, string $rendered, int $editorId): void
    {
        $this->connection->execute(
            'UPDATE `forum_posts`
             SET `content` = :content,
                 `content_rendered` = :rendered,
                 `is_edited` = 1,
                 `edited_at` = NOW(),
                 `edited_by_id` = :editor
             WHERE `id` = :id',
            ['content' => $content, 'rendered' => $rendered, 'editor' => $editorId, 'id' => $postId],
        );
    }

    /**
     * Dernier message d'un sujet, pour recalculer son « dernier message »
     * après une suppression.
     *
     * @return array<string, mixed>|null
     */
    public function latestForTopic(int $topicId): ?array
    {
        return $this->connection->selectOne(
            'SELECT `id`, `author_id`, `created_at`
             FROM `forum_posts` WHERE `topic_id` = :topic_id
             ORDER BY `id` DESC LIMIT 1',
            ['topic_id' => $topicId],
        );
    }
}
