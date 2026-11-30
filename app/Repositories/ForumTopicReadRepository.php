<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Pointeurs de lecture des sujets.
 *
 * Un sujet est non lu tant qu'il contient un message d'identifiant supérieur au
 * dernier lu — ou tant qu'aucune ligne n'existe, ce qui signifie « jamais
 * ouvert ».
 */
final class ForumTopicReadRepository extends Repository
{
    protected string $table = 'forum_topic_reads';

    /**
     * Avance le pointeur, sans jamais le faire reculer.
     *
     * GREATEST protège d'une lecture d'une page ancienne : consulter la page 1
     * d'un sujet déjà lu en entier ne doit pas le remettre en non lu.
     */
    public function markRead(int $userId, int $topicId, int $lastPostId): void
    {
        $this->connection->execute(
            'INSERT INTO `forum_topic_reads` (`user_id`, `topic_id`, `last_read_post_id`)
             VALUES (:user_id, :topic_id, :post_id)
             ON DUPLICATE KEY UPDATE
                `last_read_post_id` = GREATEST(`last_read_post_id`, VALUES(`last_read_post_id`))',
            ['user_id' => $userId, 'topic_id' => $topicId, 'post_id' => $lastPostId],
        );
    }

    /**
     * Marque tout le forum comme lu pour un membre.
     */
    public function markAllRead(int $userId): void
    {
        $this->connection->execute(
            'INSERT INTO `forum_topic_reads` (`user_id`, `topic_id`, `last_read_post_id`)
             SELECT :user_id, t.`id`, COALESCE(
                 (SELECT MAX(p.`id`) FROM `forum_posts` p WHERE p.`topic_id` = t.`id`), 0
             )
             FROM `forum_topics` t
             ON DUPLICATE KEY UPDATE
                `last_read_post_id` = GREATEST(`last_read_post_id`, VALUES(`last_read_post_id`))',
            ['user_id' => $userId],
        );
    }

    /**
     * Premier message non lu d'un sujet, pour y renvoyer directement.
     */
    public function firstUnreadPostId(int $userId, int $topicId): ?int
    {
        $id = $this->connection->scalar(
            'SELECT MIN(p.`id`)
             FROM `forum_posts` p
             WHERE p.`topic_id` = :topic_id
               AND p.`id` > COALESCE((
                   SELECT r.`last_read_post_id` FROM `forum_topic_reads` r
                   WHERE r.`user_id` = :user_id AND r.`topic_id` = :topic_id2
               ), 0)',
            ['topic_id' => $topicId, 'user_id' => $userId, 'topic_id2' => $topicId],
        );

        return $id === null ? null : (int) $id;
    }

    /**
     * Nombre de sujets comportant du nouveau, par forum.
     *
     * @return array<int, int> Indexé par identifiant de forum.
     */
    public function unreadCountByForum(int $userId): array
    {
        $rows = $this->connection->select(
            'SELECT t.`forum_id`, COUNT(*) AS `unread`
             FROM `forum_topics` t
             LEFT JOIN `forum_topic_reads` r
                ON r.`topic_id` = t.`id` AND r.`user_id` = :user_id
             WHERE EXISTS (
                 SELECT 1 FROM `forum_posts` p
                 WHERE p.`topic_id` = t.`id`
                   AND p.`id` > COALESCE(r.`last_read_post_id`, 0)
             )
             GROUP BY t.`forum_id`',
            ['user_id' => $userId],
        );

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row['forum_id']] = (int) $row['unread'];
        }

        return $counts;
    }
}
