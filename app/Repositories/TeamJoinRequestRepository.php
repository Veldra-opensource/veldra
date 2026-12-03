<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Demandes d'adhésion à une team, en attente du responsable.
 */
final class TeamJoinRequestRepository extends Repository
{
    protected string $table = 'team_join_requests';

    /**
     * @return bool true si la demande est nouvelle.
     */
    public function open(int $teamId, int $userId): bool
    {
        return $this->connection->execute(
            'INSERT IGNORE INTO `team_join_requests` (`team_id`, `user_id`) VALUES (:team_id, :user_id)',
            ['team_id' => $teamId, 'user_id' => $userId],
        ) > 0;
    }

    public function has(int $teamId, int $userId): bool
    {
        return $this->exists(['team_id' => $teamId, 'user_id' => $userId]);
    }

    /**
     * @return bool true si une demande a bien été retirée.
     */
    public function remove(int $teamId, int $userId): bool
    {
        return $this->connection->execute(
            'DELETE FROM `team_join_requests` WHERE `team_id` = :team_id AND `user_id` = :user_id',
            ['team_id' => $teamId, 'user_id' => $userId],
        ) > 0;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forTeam(int $teamId): array
    {
        return $this->connection->select(
            'SELECT j.`created_at`, u.`id`, u.`username`, u.`avatar_path`
             FROM `team_join_requests` j
             JOIN `users` u ON u.`id` = j.`user_id`
             WHERE j.`team_id` = :team_id
             ORDER BY j.`created_at` ASC',
            ['team_id' => $teamId],
        );
    }
}
