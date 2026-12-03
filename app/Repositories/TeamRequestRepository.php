<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Demandes de création de team déposées par les membres.
 */
final class TeamRequestRepository extends Repository
{
    protected string $table = 'team_requests';

    public function open(int $userId, string $name, string $slug, ?string $description, ?string $color, string $proof): int
    {
        return $this->insert([
            'user_id' => $userId,
            'name' => $name,
            'slug' => $slug,
            'description' => $description,
            'color' => $color,
            'proof' => $proof,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function pendingForUser(int $userId): ?array
    {
        return $this->connection->selectOne(
            'SELECT * FROM `team_requests`
             WHERE `user_id` = :user_id AND `status` = \'pending\'
             ORDER BY `id` DESC LIMIT 1',
            ['user_id' => $userId],
        );
    }

    /**
     * Demandes déjà tranchées de ce membre, la plus récente d'abord.
     *
     * @return array<int, array<string, mixed>>
     */
    public function closedForUser(int $userId, int $limit = 10): array
    {
        return $this->connection->select(
            'SELECT r.*, t.`slug` AS `team_slug`
             FROM `team_requests` r
             LEFT JOIN `teams` t ON t.`id` = r.`team_id`
             WHERE r.`user_id` = :user_id AND r.`status` <> \'pending\'
             ORDER BY r.`reviewed_at` DESC, r.`id` DESC
             LIMIT ' . max(1, $limit),
            ['user_id' => $userId],
        );
    }

    /**
     * Un nom est-il déjà réservé par une demande en attente ?
     */
    public function slugPending(string $slug): bool
    {
        return $this->exists(['slug' => $slug, 'status' => 'pending']);
    }

    /**
     * File du staff : la plus ancienne d'abord, avec l'ancienneté du
     * demandeur, utile pour juger une demande.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pending(): array
    {
        return $this->connection->select(
            'SELECT r.*, u.`username`, u.`created_at` AS `member_since`
             FROM `team_requests` r
             JOIN `users` u ON u.`id` = r.`user_id`
             WHERE r.`status` = \'pending\'
             ORDER BY r.`created_at` ASC, r.`id` ASC
             LIMIT 100'
        );
    }

    /**
     * Dernières décisions, pour mémoire.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentlyClosed(int $limit = 20): array
    {
        return $this->connection->select(
            'SELECT r.`id`, r.`name`, r.`status`, r.`refusal_reason`, r.`reviewed_at`,
                    u.`username`, s.`username` AS `reviewer`, t.`slug` AS `team_slug`
             FROM `team_requests` r
             JOIN `users` u ON u.`id` = r.`user_id`
             LEFT JOIN `users` s ON s.`id` = r.`reviewed_by`
             LEFT JOIN `teams` t ON t.`id` = r.`team_id`
             WHERE r.`status` <> \'pending\'
             ORDER BY r.`reviewed_at` DESC, r.`id` DESC
             LIMIT ' . max(1, $limit)
        );
    }

    public function pendingCount(): int
    {
        return $this->count(['status' => 'pending']);
    }

    /**
     * Clôt une demande en attente. Renvoie false si elle ne l'était plus :
     * deux membres du staff qui tranchent en même temps ne créent pas deux
     * teams.
     */
    public function close(int $id, string $status, int $staffId, ?string $reason, ?int $teamId): bool
    {
        return $this->connection->execute(
            'UPDATE `team_requests`
             SET `status` = :status, `refusal_reason` = :reason, `reviewed_by` = :staff,
                 `reviewed_at` = NOW(), `team_id` = :team_id
             WHERE `id` = :id AND `status` = \'pending\'',
            [
                'status' => $status,
                'reason' => $reason,
                'staff' => $staffId,
                'team_id' => $teamId,
                'id' => $id,
            ],
        ) > 0;
    }

    /**
     * Retrait d'une demande par son auteur, tant qu'elle est en attente.
     */
    public function withdraw(int $id, int $userId): bool
    {
        return $this->connection->execute(
            'DELETE FROM `team_requests` WHERE `id` = :id AND `user_id` = :user_id AND `status` = \'pending\'',
            ['id' => $id, 'user_id' => $userId],
        ) > 0;
    }
}
