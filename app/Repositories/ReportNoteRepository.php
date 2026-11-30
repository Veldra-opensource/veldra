<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Notes internes du staff sur les signalements (FEATURES.md).
 *
 * Visibles du staff uniquement : jamais rendues dans une vue côté membre, et
 * jamais incluses dans le détail renvoyé à un signaleur.
 */
final class ReportNoteRepository extends Repository
{
    protected string $table = 'report_notes';

    /**
     * Notes d'un signalement, de la plus ancienne à la plus récente.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forReport(int $reportId): array
    {
        return $this->connection->select(
            'SELECT n.`id`, n.`note`, n.`created_at`, u.`username` AS `author_name`
             FROM `report_notes` n
             JOIN `users` u ON u.`id` = n.`author_id`
             WHERE n.`report_id` = :report_id
             ORDER BY n.`created_at` ASC, n.`id` ASC',
            ['report_id' => $reportId],
        );
    }

    public function add(int $reportId, int $authorId, string $note): int
    {
        $this->connection->execute(
            'INSERT INTO `report_notes` (`report_id`, `author_id`, `note`)
             VALUES (:report_id, :author_id, :note)',
            [
                'report_id' => $reportId,
                'author_id' => $authorId,
                'note' => mb_substr(trim($note), 0, 2000),
            ],
        );

        return $this->connection->lastInsertId();
    }

    public function delete(int $id): int
    {
        return $this->connection->execute(
            'DELETE FROM `report_notes` WHERE `id` = :id',
            ['id' => $id],
        );
    }
}
