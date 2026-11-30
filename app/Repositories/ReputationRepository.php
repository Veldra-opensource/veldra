<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Registre des mouvements de réputation.
 *
 * Le score d'un membre est la somme de ses lignes ; `users.reputation` n'en est
 * qu'un cache, recalculable à tout moment depuis cette table.
 */
final class ReputationRepository extends Repository
{
    protected string $table = 'reputation_events';

    /**
     * Enregistre un mouvement.
     *
     * `INSERT IGNORE` rend l'appel idempotent grâce à la clé d'unicité : deux
     * enregistrements pour le même geste ne peuvent pas cumuler.
     *
     * @return bool true si le mouvement a été créé, false s'il existait déjà.
     */
    public function record(
        int $userId,
        ?int $actorId,
        int $delta,
        string $reason,
        ?string $subjectType = null,
        ?int $subjectId = null,
    ): bool {
        return $this->connection->execute(
            'INSERT IGNORE INTO `reputation_events`
                (`user_id`, `actor_id`, `delta`, `reason`, `subject_type`, `subject_id`)
             VALUES (:user_id, :actor_id, :delta, :reason, :subject_type, :subject_id)',
            [
                'user_id' => $userId,
                'actor_id' => $actorId,
                'delta' => $delta,
                'reason' => $reason,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
            ],
        ) > 0;
    }

    /**
     * Retire le mouvement d'un acteur sur un objet précis.
     */
    public function revoke(int $userId, ?int $actorId, string $reason, string $subjectType, int $subjectId): void
    {
        $this->connection->execute(
            'DELETE FROM `reputation_events`
             WHERE `user_id` = :user_id
               AND `actor_id` <=> :actor_id
               AND `reason` = :reason
               AND `subject_type` = :subject_type
               AND `subject_id` = :subject_id',
            [
                'user_id' => $userId,
                'actor_id' => $actorId,
                'reason' => $reason,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
            ],
        );
    }

    /**
     * Retire tous les mouvements liés à un objet.
     *
     * Appelé quand l'objet disparaît : sans cela, les points survivraient à ce
     * qui les avait justifiés.
     */
    public function revokeForSubject(string $subjectType, int $subjectId): void
    {
        $this->connection->execute(
            'DELETE FROM `reputation_events`
             WHERE `subject_type` = :subject_type AND `subject_id` = :subject_id',
            ['subject_type' => $subjectType, 'subject_id' => $subjectId],
        );
    }

    /**
     * Bénéficiaires des mouvements portant sur un objet.
     *
     * Sert à savoir quels scores recalculer avant de supprimer l'objet.
     *
     * @return array<int, int>
     */
    public function beneficiariesOfSubject(string $subjectType, int $subjectId): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['user_id'],
            $this->connection->select(
                'SELECT DISTINCT `user_id` FROM `reputation_events`
                 WHERE `subject_type` = :subject_type AND `subject_id` = :subject_id',
                ['subject_type' => $subjectType, 'subject_id' => $subjectId],
            ),
        );
    }

    /** Score réel, calculé depuis le registre. */
    public function totalFor(int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COALESCE(SUM(`delta`), 0) FROM `reputation_events` WHERE `user_id` = :user_id',
            ['user_id' => $userId],
        );
    }

    /**
     * Points déjà accordés par un membre à un autre depuis un horodatage.
     *
     * Alimente le garde-fou anti-complaisance (ANTI_ABUSE.md).
     */
    public function grantedSince(int $actorId, int $userId, string $since): int
    {
        return (int) $this->connection->scalar(
            'SELECT COALESCE(SUM(`delta`), 0) FROM `reputation_events`
             WHERE `actor_id` = :actor_id AND `user_id` = :user_id AND `created_at` >= :since',
            ['actor_id' => $actorId, 'user_id' => $userId, 'since' => $since],
        );
    }

    /**
     * Répartition du score par motif.
     *
     * @return array<int, array{reason: string, total: int, count: int}>
     */
    public function breakdownFor(int $userId): array
    {
        /** @var array<int, array{reason: string, total: int, count: int}> $rows */
        $rows = $this->connection->select(
            'SELECT `reason`, SUM(`delta`) AS `total`, COUNT(*) AS `count`
             FROM `reputation_events`
             WHERE `user_id` = :user_id
             GROUP BY `reason`
             ORDER BY `total` DESC',
            ['user_id' => $userId],
        );

        return $rows;
    }
}
