<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Avertissements émis par la modération (ANTI_ABUSE.md).
 *
 * Un avertissement « court » tant qu'il n'est ni expiré ni révoqué. Les listes
 * distinguent le présent (avertissements actifs) du passé (historique).
 */
final class WarningRepository extends Repository
{
    protected string $table = 'user_warnings';

    public const LEVELS = [1 => 'Rappel', 2 => 'Avertissement', 3 => 'Avertissement sévère'];

    /**
     * Avertissements en cours pour un membre (ni expirés, ni révoqués).
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeForUser(int $userId): array
    {
        return $this->connection->select(
            'SELECT `id`, `level`, `reason`, `issued_at`, `expires_at`
             FROM `user_warnings`
             WHERE `user_id` = :user_id
               AND `revoked_at` IS NULL
               AND (`expires_at` IS NULL OR `expires_at` > NOW())
             ORDER BY `issued_at` DESC',
            ['user_id' => $userId],
        );
    }

    /**
     * Avertissements en cours, du plus récent au plus ancien.
     *
     * @return array<int, array<string, mixed>>
     */
    public function active(int $limit, int $offset): array
    {
        return $this->connection->select(
            'SELECT w.`id`, w.`level`, w.`reason`, w.`issued_at`, w.`expires_at`,
                    u.`username` AS `target_name`,
                    s.`username` AS `issuer_name`
             FROM `user_warnings` w
             JOIN `users` u ON u.`id` = w.`user_id`
             JOIN `users` s ON s.`id` = w.`issued_by`
             WHERE w.`revoked_at` IS NULL
               AND (w.`expires_at` IS NULL OR w.`expires_at` > NOW())
             ORDER BY w.`issued_at` DESC
             LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );
    }

    public function countActive(): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `user_warnings`
             WHERE `revoked_at` IS NULL
               AND (`expires_at` IS NULL OR `expires_at` > NOW())'
        );
    }

    /**
     * Historique des avertissements d'un membre (révocations comprises).
     *
     * @return array<int, array<string, mixed>>
     */
    public function historyForUser(int $userId): array
    {
        return $this->connection->select(
            'SELECT `id`, `level`, `reason`, `issued_at`, `expires_at`, `revoked_at`
             FROM `user_warnings`
             WHERE `user_id` = :user_id
             ORDER BY `issued_at` DESC',
            ['user_id' => $userId],
        );
    }

    /**
     * Historique complet, révocations comprises.
     *
     * @return array<int, array<string, mixed>>
     */
    public function history(int $limit, int $offset): array
    {
        return $this->connection->select(
            'SELECT w.`id`, w.`level`, w.`reason`, w.`issued_at`, w.`expires_at`,
                    w.`revoked_at`, u.`username` AS `target_name`,
                    s.`username` AS `issuer_name`, r.`username` AS `revoker_name`
             FROM `user_warnings` w
             JOIN `users` u ON u.`id` = w.`user_id`
             JOIN `users` s ON s.`id` = w.`issued_by`
             LEFT JOIN `users` r ON r.`id` = w.`revoked_by`
             ORDER BY w.`issued_at` DESC
             LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );
    }

    public function countHistory(): int
    {
        return (int) $this->connection->scalar('SELECT COUNT(*) FROM `user_warnings`');
    }

    public function find(int $id): ?array
    {
        $row = $this->connection->selectOne(
            'SELECT w.*, u.`username` AS `target_name`
             FROM `user_warnings` w
             JOIN `users` u ON u.`id` = w.`user_id`
             WHERE w.`id` = :id LIMIT 1',
            ['id' => $id],
        );

        return $row === null ? null : $row;
    }

    /**
     * Émet un avertissement.
     */
    public function issue(int $userId, int $level, string $reason, int $issuedBy, ?string $expiresAt): int
    {
        $this->connection->execute(
            'INSERT INTO `user_warnings` (`user_id`, `level`, `reason`, `issued_by`, `expires_at`)
             VALUES (:user_id, :level, :reason, :issued_by, :expires_at)',
            [
                'user_id' => $userId,
                'level' => $level,
                'reason' => mb_substr(trim($reason), 0, 255),
                'issued_by' => $issuedBy,
                'expires_at' => $expiresAt === null || $expiresAt === '' ? null : $expiresAt,
            ],
        );

        return $this->connection->lastInsertId();
    }

    /**
     * Lève un avertissement. Ne renvoie rien si l'avertissement est déjà levé.
     */
    public function revoke(int $id, int $revokedBy): bool
    {
        return $this->connection->execute(
            'UPDATE `user_warnings`
             SET `revoked_at` = NOW(), `revoked_by` = :revoked_by
             WHERE `id` = :id AND `revoked_at` IS NULL',
            ['revoked_by' => $revokedBy, 'id' => $id],
        ) > 0;
    }

    /**
     * Avertissements expirés depuis moins de 24h, non levés manuellement.
     *
     * Sert à la tâche d'expiration : notifier le membre que son avertissement
     * a pris fin. La fenêtre de 24h évite de renotifier à chaque passe.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentlyExpired(): array
    {
        return $this->connection->select(
            'SELECT `id`, `user_id`, `level`
             FROM `user_warnings`
             WHERE `revoked_at` IS NULL
               AND `expires_at` IS NOT NULL
               AND `expires_at` <= NOW()
               AND `expires_at` > DATE_SUB(NOW(), INTERVAL 24 HOUR)'
        );
    }
}
