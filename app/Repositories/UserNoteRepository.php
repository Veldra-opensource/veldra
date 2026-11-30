<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Notes internes du staff sur les membres (FEATURES.md).
 *
 * Visibles du staff uniquement : jamais rendues dans une vue membre.
 */
final class UserNoteRepository extends Repository
{
    protected string $table = 'user_notes';

    /**
     * Notes d'un membre, de la plus récente à la plus ancienne.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forUser(int $userId): array
    {
        return $this->connection->select(
            'SELECT n.`id`, n.`note`, n.`created_at`, u.`username` AS `author_name`
             FROM `user_notes` n
             JOIN `users` u ON u.`id` = n.`author_id`
             WHERE n.`user_id` = :user_id
             ORDER BY n.`created_at` DESC, n.`id` DESC',
            ['user_id' => $userId],
        );
    }

    public function add(int $userId, int $authorId, string $note): int
    {
        $this->connection->execute(
            'INSERT INTO `user_notes` (`user_id`, `author_id`, `note`)
             VALUES (:user_id, :author_id, :note)',
            [
                'user_id' => $userId,
                'author_id' => $authorId,
                'note' => mb_substr(trim($note), 0, 2000),
            ],
        );

        return $this->connection->lastInsertId();
    }

    public function delete(int $id): int
    {
        return $this->connection->execute(
            'DELETE FROM `user_notes` WHERE `id` = :id',
            ['id' => $id],
        );
    }
}
