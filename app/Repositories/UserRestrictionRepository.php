<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Historique des restrictions appliquées à un membre.
 *
 * Chaque entrée consigne le niveau, l'auteur, la raison et l'échéance.
 * L'annulation d'une restriction (retour au niveau 0) est aussi enregistrée
 * avec `lifted_at` et `lifted_by`.
 */
final class UserRestrictionRepository extends Repository
{
    protected string $table = 'user_restrictions';

    /**
     * Enregistre un changement de restriction.
     */
    public function record(
        int $userId,
        int $level,
        int $setBy,
        ?string $reason = null,
        ?string $expiresAt = null,
    ): int {
        $this->connection->execute(
            'INSERT INTO `user_restrictions`
                (`user_id`, `level`, `reason`, `set_by`, `expires_at`)
             VALUES (:uid, :lvl, :rsn, :sby, :exp)',
            [
                'uid' => $userId,
                'lvl' => $level,
                'rsn' => $reason,
                'sby' => $setBy,
                'exp' => $expiresAt,
            ],
        );

        return (int) $this->connection->lastInsertId();
    }

    /**
     * Marque la restriction active comme levée.
     */
    /**
     * Le staff a-t-il posé une restriction encore active sur ce compte ?
     * Une telle restriction ne redescend jamais automatiquement.
     */
    public function hasActiveStaffRestriction(int $userId): bool
    {
        return (bool) $this->connection->scalar(
            'SELECT EXISTS (
                SELECT 1 FROM `user_restrictions`
                WHERE `user_id` = :uid AND `level` > 0 AND `lifted_at` IS NULL
                  AND (`expires_at` IS NULL OR `expires_at` > NOW())
             )',
            ['uid' => $userId],
        );
    }

    public function markLifted(int $userId, int $liftedBy): void
    {
        $this->connection->execute(
            'UPDATE `user_restrictions`
             SET `lifted_at` = NOW(), `lifted_by` = :sby
             WHERE `user_id` = :uid AND `lifted_at` IS NULL
             ORDER BY `id` DESC LIMIT 1',
            ['uid' => $userId, 'sby' => $liftedBy],
        );
    }

    /**
     * Historique complet d'un membre, du plus récent au plus ancien.
     *
     * @return array<int, array<string, mixed>>
     */
    public function historyForUser(int $userId): array
    {
        return $this->connection->select(
            'SELECT r.*,
                    u.username AS set_by_name,
                    l.username AS lifted_by_name
             FROM `user_restrictions` r
             LEFT JOIN `users` u ON u.id = r.set_by
             LEFT JOIN `users` l ON l.id = r.lifted_by
             WHERE r.user_id = :uid
             ORDER BY r.created_at DESC',
            ['uid' => $userId],
        );
    }
}
