<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Notes partagées du staff.
 *
 * Post-it persistants, visibles par tout le staff ayant accès au chat.
 * Contrairement aux user_notes (par membre) ou report_notes (par
 * signalement), celles-ci sont globales et non rattachées à un objet.
 */
final class StaffNoteRepository extends Repository
{
    protected string $table = 'staff_notes';

    /**
     * Notes récentes, de la plus nouvelle à la plus ancienne.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recent(int $limit = 20): array
    {
        return $this->connection->select(
            'SELECT n.*, u.`username` AS `author_name`
             FROM `staff_notes` n
             LEFT JOIN `users` u ON u.`id` = n.`author_id`
             ORDER BY n.`updated_at` DESC
             LIMIT ' . max(1, $limit)
        );
    }

    /**
     * Une note par son identifiant.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $rows = $this->connection->select(
            'SELECT n.*, u.`username` AS `author_name`
             FROM `staff_notes` n
             LEFT JOIN `users` u ON u.`id` = n.`author_id`
             WHERE n.`id` = :id
             LIMIT 1',
            ['id' => $id],
        );

        return $rows[0] ?? null;
    }

    public function create(int $authorId, string $title, string $content, string $color = 'default'): int
    {
        return $this->insert([
            'author_id' => $authorId,
            'title' => mb_substr($title, 0, 190),
            'content' => $content,
            'color' => mb_substr($color, 0, 20),
        ]);
    }
}
