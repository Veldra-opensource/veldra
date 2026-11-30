<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Annonces de l'administration (FEATURES.md).
 *
 * Seules les annonces actives sont diffusées ; l'écriture distingue la
 * publication (active) de la simple création (brouillon désactivé).
 */
final class AnnouncementRepository extends Repository
{
    protected string $table = 'announcements';

    /**
     * Annonces actives pour l'accueil, de la plus récente à la plus ancienne.
     *
     * @return array<int, array<string, mixed>>
     */
    public function active(int $limit = 5): array
    {
        return $this->connection->select(
            'SELECT a.`id`, a.`title`, a.`content_rendered`, a.`created_at`,
                    u.`username` AS `author_name`
             FROM `announcements` a
             JOIN `users` u ON u.`id` = a.`author_id`
             WHERE a.`is_active` = 1
             ORDER BY a.`created_at` DESC, a.`id` DESC
             LIMIT ' . max(1, $limit)
        );
    }

    public function countActive(): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `announcements` WHERE `is_active` = 1'
        );
    }

    /**
     * Annonces actives paginées, pour la page publique « Actualités ».
     *
     * @return array<int, array<string, mixed>>
     */
    public function activePaginated(int $limit, int $offset): array
    {
        return $this->connection->select(
            'SELECT a.`id`, a.`title`, a.`content_rendered`, a.`created_at`,
                    u.`username` AS `author_name`
             FROM `announcements` a
             JOIN `users` u ON u.`id` = a.`author_id`
             WHERE a.`is_active` = 1
             ORDER BY a.`created_at` DESC, a.`id` DESC
             LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );
    }

    /**
     * Toutes les annonces, de la plus récente à la plus ancienne.
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(int $limit, int $offset): array
    {
        return $this->connection->select(
            'SELECT a.`id`, a.`title`, a.`content_rendered`, a.`is_active`, a.`created_at`,
                    u.`username` AS `author_name`
             FROM `announcements` a
             JOIN `users` u ON u.`id` = a.`author_id`
             ORDER BY a.`created_at` DESC, a.`id` DESC
             LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );
    }

    public function countAll(): int
    {
        return (int) $this->connection->scalar('SELECT COUNT(*) FROM `announcements`');
    }

    /**
     * Publie une annonce (rendue côté service).
     */
    public function create(string $title, string $content, string $contentRendered, int $authorId): int
    {
        $this->connection->execute(
            'INSERT INTO `announcements` (`title`, `content`, `content_rendered`, `author_id`, `is_active`)
             VALUES (:title, :content, :content_rendered, :author_id, 1)',
            [
                'title' => mb_substr(trim($title), 0, 120),
                'content' => $content,
                'content_rendered' => $contentRendered,
                'author_id' => $authorId,
            ],
        );

        return $this->connection->lastInsertId();
    }

    public function setActive(int $id, bool $active): void
    {
        $this->connection->execute(
            'UPDATE `announcements` SET `is_active` = :active WHERE `id` = :id',
            ['active' => $active ? 1 : 0, 'id' => $id],
        );
    }

    public function delete(int $id): int
    {
        return $this->connection->execute('DELETE FROM `announcements` WHERE `id` = :id', ['id' => $id]);
    }

    public function find(int $id): ?array
    {
        $row = $this->connection->selectOne(
            'SELECT a.*, u.`username` AS `author_name`
             FROM `announcements` a
             JOIN `users` u ON u.`id` = a.`author_id`
             WHERE a.`id` = :id LIMIT 1',
            ['id' => $id],
        );

        return $row === null ? null : $row;
    }
}
