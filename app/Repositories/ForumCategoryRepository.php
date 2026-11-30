<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Catégories du forum.
 *
 * La lecture de l'accueil charge catégories et forums en une seule requête.
 * Les compteurs (sujets, messages, dernier message) sont calculés à la volée
 * par sous-requêtes : ils reflètent toujours la réalité, sans dépendre des
 * compteurs dénormalisés qui peuvent diverger.
 */
final class ForumCategoryRepository extends Repository
{
    protected string $table = 'forum_categories';

    /**
     * Toutes les catégories actives avec leurs forums.
     *
     * @return array<int, array<string, mixed>>
     */
    public function indexWithForums(): array
    {
        return $this->connection->select(
            'SELECT
                c.`id` AS `category_id`,
                c.`name` AS `category_name`,
                c.`slug` AS `category_slug`,
                c.`description` AS `category_description`,
                c.`position` AS `category_position`,
                f.`id` AS `forum_id`,
                f.`name` AS `forum_name`,
                f.`slug` AS `forum_slug`,
                f.`description` AS `forum_description`,
                f.`position` AS `forum_position`,
                (SELECT COUNT(*) FROM `forum_topics` t WHERE t.`forum_id` = f.`id`) AS `topic_count`,
                (SELECT COUNT(*) FROM `forum_posts` p JOIN `forum_topics` t ON t.`id` = p.`topic_id`
                    WHERE t.`forum_id` = f.`id`) AS `post_count`,
                (SELECT t2.`id` FROM `forum_topics` t2 WHERE t2.`forum_id` = f.`id`
                    ORDER BY t2.`last_post_at` DESC, t2.`id` DESC LIMIT 1) AS `last_topic_id`,
                (SELECT t3.`title` FROM `forum_topics` t3 WHERE t3.`forum_id` = f.`id`
                    ORDER BY t3.`last_post_at` DESC, t3.`id` DESC LIMIT 1) AS `last_topic_title`,
                (SELECT MAX(t4.`last_post_at`) FROM `forum_topics` t4
                    WHERE t4.`forum_id` = f.`id`) AS `last_post_at`,
                u.`username` AS `last_poster_name`
             FROM `forum_categories` c
             JOIN `forum_forums` f ON f.`category_id` = c.`id`
             LEFT JOIN `users` u ON u.`id` = (
                 SELECT t5.`last_poster_id` FROM `forum_topics` t5 WHERE t5.`forum_id` = f.`id`
                 ORDER BY t5.`last_post_at` DESC, t5.`id` DESC LIMIT 1
             )
             WHERE c.`is_active` = 1 AND f.`is_active` = 1
             ORDER BY c.`position` ASC, c.`id` ASC, f.`position` ASC, f.`id` ASC'
        );
    }
}
