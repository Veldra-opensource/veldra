<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * File des signalements.
 *
 * Une seule file pour tous les modules : le staff surveille un endroit, et
 * l'ajout d'un module ne crée pas une nouvelle boîte à surveiller.
 */
final class ReportRepository extends Repository
{
    protected string $table = 'reports';

    /**
     * Dépose un signalement.
     *
     * `INSERT IGNORE` s'appuie sur l'unicité (signaleur, objet) : signaler deux
     * fois le même contenu ne crée pas de doublon dans la file.
     *
     * @return bool true si le signalement a été enregistré.
     */
    public function open(
        int $reporterId,
        string $subjectType,
        int $subjectId,
        string $reason,
        ?string $details,
    ): bool {
        return $this->connection->execute(
            'INSERT IGNORE INTO `reports`
                (`reporter_id`, `subject_type`, `subject_id`, `reason`, `details`)
             VALUES (:reporter_id, :subject_type, :subject_id, :reason, :details)',
            [
                'reporter_id' => $reporterId,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'reason' => $reason,
                'details' => $details,
            ],
        ) > 0;
    }

    /** Signalements en attente, pour la pastille du staff. */
    public function openCount(): int
    {
        return $this->count(['status' => 'open']);
    }

    /**
     * Signalements en attente depuis plus d'un certain nombre d'heures.
     *
     * Ceux-là ont franchi le délai de traitement raisonnable : ils méritent
     * d'être mis en avant plutôt que noyés dans la file.
     */
    public function openOlderThan(int $hours): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `reports`
             WHERE `status` = "open" AND `created_at` < (NOW() - INTERVAL :hours HOUR)',
            ['hours' => max(1, $hours)],
        );
    }

    /**
     * File paginée, du plus ancien au plus récent.
     *
     * Les plus anciens d'abord : un signalement qui attend est celui qu'il faut
     * traiter, pas le dernier arrivé.
     *
     * @return array<int, array<string, mixed>>
     */
    public function paginate(string $status, int $limit, int $offset): array
    {
        return $this->connection->select(
            'SELECT r.*, u.`username` AS `reporter_name`, h.`username` AS `handler_name`,
                    tc.`torrent_id` AS `torrent_id`
             FROM `reports` r
             JOIN `users` u ON u.`id` = r.`reporter_id`
             LEFT JOIN `users` h ON h.`id` = r.`handled_by`
             LEFT JOIN `torrent_comments` tc
                 ON r.`subject_type` = "torrent_comment" AND tc.`id` = r.`subject_id`
             WHERE r.`status` = :status
             ORDER BY r.`created_at` ASC
             LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            ['status' => $status],
        );
    }

    public function countByStatus(string $status): int
    {
        return $this->count(['status' => $status]);
    }

    /**
     * Clôt un signalement.
     */
    public function close(int $id, int $handlerId, string $status, ?string $resolution): void
    {
        $this->connection->execute(
            'UPDATE `reports`
             SET `status` = :status, `handled_by` = :handler, `handled_at` = NOW(), `resolution` = :resolution
             WHERE `id` = :id AND `status` = "open"',
            ['status' => $status, 'handler' => $handlerId, 'resolution' => $resolution, 'id' => $id],
        );
    }

    /**
     * Clôt d'office tous les signalements portant sur un objet disparu.
     *
     * Un message supprimé ne doit pas laisser un signalement orphelin que
     * personne ne pourra plus consulter.
     */
    public function closeForSubject(string $subjectType, int $subjectId, string $resolution): void
    {
        $this->connection->execute(
            'UPDATE `reports`
             SET `status` = "handled", `handled_at` = NOW(), `resolution` = :resolution
             WHERE `subject_type` = :subject_type AND `subject_id` = :subject_id AND `status` = "open"',
            ['resolution' => $resolution, 'subject_type' => $subjectType, 'subject_id' => $subjectId],
        );
    }

    /**
     * Détail d'un signalement, avec l'auteur du dépôt et le rapporteur.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $row = $this->connection->selectOne(
            'SELECT r.*, u.`username` AS `reporter_name`, h.`username` AS `handler_name`
             FROM `reports` r
             JOIN `users` u ON u.`id` = r.`reporter_id`
             LEFT JOIN `users` h ON h.`id` = r.`handled_by`
             WHERE r.`id` = :id LIMIT 1',
            ['id' => $id],
        );

        return $row === null ? null : $row;
    }
}
