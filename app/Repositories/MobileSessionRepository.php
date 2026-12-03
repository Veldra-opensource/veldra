<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;
use SensitiveParameter;

/**
 * Sessions de l'application mobile.
 *
 * Seule l'empreinte du jeton est stockée : une fuite de la table ne donne
 * accès à aucun compte.
 */
final class MobileSessionRepository extends Repository
{
    protected string $table = 'mobile_sessions';

    public function create(int $userId, string $deviceName, #[SensitiveParameter] string $hash, string $expiresAt): int
    {
        return $this->insert([
            'user_id' => $userId,
            'device_name' => $deviceName,
            'token_hash' => $hash,
            'expires_at' => $expiresAt,
        ]);
    }

    /**
     * Compte lié à une session encore valide.
     *
     * Un compte supprimé n'a plus de session, même si la ligne vit encore le
     * temps que la suppression se propage.
     *
     * @return array{id: int, user_id: int, elevated: bool}|null
     */
    public function activeByHash(#[SensitiveParameter] string $hash): ?array
    {
        $row = $this->connection->selectOne(
            'SELECT s.`id`, s.`user_id`, (s.`elevated_until` IS NOT NULL AND s.`elevated_until` > NOW()) AS `elevated`
             FROM `mobile_sessions` s
             INNER JOIN `users` u ON u.`id` = s.`user_id` AND u.`deleted_at` IS NULL
             WHERE s.`token_hash` = :hash AND s.`revoked_at` IS NULL AND s.`expires_at` > NOW()
             LIMIT 1',
            ['hash' => $hash],
        );

        return $row === null ? null : [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'elevated' => (bool) $row['elevated'],
        ];
    }

    /**
     * Sessions actives d'un membre, pour qu'il voie ses appareils connectés.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeFor(int $userId): array
    {
        return $this->connection->select(
            'SELECT `id`, `device_name`, `created_at`, `expires_at`
             FROM `mobile_sessions`
             WHERE `user_id` = :user_id AND `revoked_at` IS NULL AND `expires_at` > NOW()
             ORDER BY `created_at` DESC',
            ['user_id' => $userId],
        );
    }

    public function countActiveFor(int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `mobile_sessions`
             WHERE `user_id` = :user_id AND `revoked_at` IS NULL AND `expires_at` > NOW()',
            ['user_id' => $userId],
        );
    }

    /**
     * Révoque la plus ancienne session active d'un membre.
     */
    public function revokeOldestFor(int $userId): void
    {
        $this->connection->execute(
            'UPDATE `mobile_sessions` SET `revoked_at` = NOW()
             WHERE `user_id` = :user_id AND `revoked_at` IS NULL
             ORDER BY `created_at` ASC, `id` ASC
             LIMIT 1',
            ['user_id' => $userId],
        );
    }

    /**
     * Marque la session comme vérifiée pour l'administration jusqu'à `$until`.
     */
    public function elevate(int $id, int $userId, string $until): void
    {
        $this->connection->execute(
            'UPDATE `mobile_sessions` SET `elevated_until` = :until
             WHERE `id` = :id AND `user_id` = :user_id AND `revoked_at` IS NULL',
            ['until' => $until, 'id' => $id, 'user_id' => $userId],
        );
    }

    public function dropElevation(int $id, int $userId): void
    {
        $this->connection->execute(
            'UPDATE `mobile_sessions` SET `elevated_until` = NULL WHERE `id` = :id AND `user_id` = :user_id',
            ['id' => $id, 'user_id' => $userId],
        );
    }

    public function revoke(int $id, int $userId): bool
    {
        return $this->connection->execute(
            'UPDATE `mobile_sessions` SET `revoked_at` = NOW()
             WHERE `id` = :id AND `user_id` = :user_id AND `revoked_at` IS NULL',
            ['id' => $id, 'user_id' => $userId],
        ) === 1;
    }

    public function revokeAllFor(int $userId): int
    {
        return $this->connection->execute(
            'UPDATE `mobile_sessions` SET `revoked_at` = NOW()
             WHERE `user_id` = :user_id AND `revoked_at` IS NULL',
            ['user_id' => $userId],
        );
    }

    /**
     * Efface les sessions expirées ou révoquées depuis plus d'un jour.
     */
    public function purge(): int
    {
        return $this->connection->execute(
            'DELETE FROM `mobile_sessions`
             WHERE `expires_at` < NOW() - INTERVAL 1 DAY
                OR `revoked_at` < NOW() - INTERVAL 1 DAY',
        );
    }
}
