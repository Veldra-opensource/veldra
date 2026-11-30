<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Demandes de contenu des membres.
 */
final class ContentRequestRepository extends Repository
{
    protected string $table = 'content_requests';

    /**
     * Crée une demande ouverte.
     */
    public function create(
        int $userId,
        string $title,
        ?string $description,
        ?int $categoryId,
        ?int $year,
        ?string $referenceUrl,
    ): int {
        return $this->insert([
            'user_id' => $userId,
            'title' => $title,
            'year' => $year,
            'reference_url' => $referenceUrl,
            'description' => $description,
            'category_id' => $categoryId,
        ]);
    }

    /**
     * Liste paginée, ouvertes d'abord, avec demandeur, catégorie et torrent lié.
     *
     * @return array<int, array<string, mixed>>
     */
    public function paginate(int $limit, int $offset): array
    {
        return $this->connection->select(
            "SELECT r.`id`, r.`user_id`, r.`title`, r.`year`, r.`reference_url`, r.`description`, r.`status`,
                    r.`created_at`, r.`filled_at`,
                    u.`username` AS `requester_name`,
                    c.`name` AS `category_name`, c.`slug` AS `category_slug`,
                    t.`id` AS `torrent_id`, t.`title` AS `torrent_title`
             FROM `content_requests` r
             JOIN `users` u ON u.`id` = r.`user_id`
             LEFT JOIN `torrent_categories` c ON c.`id` = r.`category_id`
             LEFT JOIN `torrents` t ON t.`id` = r.`torrent_id`
             ORDER BY (r.`status` = 'open') DESC, r.`created_at` DESC, r.`id` DESC
             LIMIT " . max(1, $limit) . " OFFSET " . max(0, $offset)
        );
    }

    /**
     * Marque une demande comme remplie, en la liant éventuellement à un torrent.
     */
    public function markFilled(int $id, ?int $torrentId): void
    {
        $this->connection->execute(
            "UPDATE `content_requests`
             SET `status` = 'filled', `torrent_id` = :torrent_id, `filled_at` = NOW()
             WHERE `id` = :id",
            ['torrent_id' => $torrentId, 'id' => $id],
        );
    }

    /**
     * Retire une demande ; l'appartenance est vérifiée (seul l'auteur).
     */
    public function deleteForUser(int $id, int $userId): bool
    {
        return $this->connection->execute(
            'DELETE FROM `content_requests` WHERE `id` = :id AND `user_id` = :user_id',
            ['id' => $id, 'user_id' => $userId],
        ) > 0;
    }
}
