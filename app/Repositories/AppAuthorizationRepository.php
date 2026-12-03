<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;
use SensitiveParameter;

/**
 * Codes d'autorisation d'application (empreintes seulement).
 */
final class AppAuthorizationRepository extends Repository
{
    protected string $table = 'app_authorizations';

    /**
     * L'échéance est calculée par la base, comme les comparaisons qui la
     * relisent : l'heure de PHP et celle de MySQL peuvent différer.
     */
    public function create(
        int $userId,
        string $client,
        #[SensitiveParameter] string $hash,
        string $challenge,
        int $ttlSeconds,
    ): void {
        // Un seul code en attente par membre et par application.
        $this->connection->execute(
            'DELETE FROM `app_authorizations`
             WHERE `user_id` = :user_id AND `client` = :client AND `used_at` IS NULL',
            ['user_id' => $userId, 'client' => $client],
        );
        $this->connection->execute(
            'INSERT INTO `app_authorizations` (`user_id`, `client`, `code_hash`, `code_challenge`, `expires_at`)
             VALUES (:user_id, :client, :hash, :challenge, NOW() + INTERVAL :ttl SECOND)',
            ['user_id' => $userId, 'client' => $client, 'hash' => $hash, 'challenge' => $challenge, 'ttl' => $ttlSeconds],
        );
    }

    /**
     * Code encore valable : compte, application et empreinte annoncée.
     *
     * @return array{user_id: int, client: string, code_challenge: string}|null
     */
    public function pending(#[SensitiveParameter] string $hash): ?array
    {
        $row = $this->connection->selectOne(
            'SELECT a.`user_id`, a.`client`, a.`code_challenge` FROM `app_authorizations` a
             INNER JOIN `users` u ON u.`id` = a.`user_id` AND u.`deleted_at` IS NULL
             WHERE a.`code_hash` = :hash AND a.`used_at` IS NULL AND a.`expires_at` > NOW()
             LIMIT 1',
            ['hash' => $hash],
        );

        return $row === null ? null : [
            'user_id' => (int) $row['user_id'],
            'client' => (string) $row['client'],
            'code_challenge' => (string) $row['code_challenge'],
        ];
    }

    /**
     * Consomme un code : une seule requête conditionnelle, si bien que deux
     * échanges simultanés du même code ne peuvent pas tous deux réussir.
     */
    public function consume(#[SensitiveParameter] string $hash): bool
    {
        return $this->connection->execute(
            'UPDATE `app_authorizations` SET `used_at` = NOW()
             WHERE `code_hash` = :hash AND `used_at` IS NULL AND `expires_at` > NOW()',
            ['hash' => $hash],
        ) === 1;
    }

    public function purge(): int
    {
        return $this->connection->execute(
            'DELETE FROM `app_authorizations` WHERE `expires_at` < NOW() - INTERVAL 1 DAY',
        );
    }
}
