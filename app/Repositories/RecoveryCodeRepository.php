<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;
use SensitiveParameter;

/**
 * Codes de récupération de compte.
 *
 * Les codes sont stockés hachés : on ne peut donc pas retrouver une ligne par
 * son code, seulement énumérer les codes actifs d'un compte pour les comparer
 * un à un.
 */
final class RecoveryCodeRepository extends Repository
{
    protected string $table = 'user_recovery_codes';

    /**
     * Remplace le lot d'un compte : les anciens codes cessent de valoir.
     */
    public function deleteAllFor(int $userId): void
    {
        $this->connection->execute(
            'DELETE FROM `user_recovery_codes` WHERE `user_id` = :user_id',
            ['user_id' => $userId],
        );
    }

    public function add(int $userId, #[SensitiveParameter] string $codeHash): void
    {
        $this->insert(['user_id' => $userId, 'code_hash' => $codeHash]);
    }

    /**
     * Codes encore utilisables d'un compte.
     *
     * @return array<int, array{id: int, code_hash: string}>
     */
    public function activeFor(int $userId): array
    {
        /** @var array<int, array{id: int, code_hash: string}> $rows */
        $rows = $this->connection->select(
            'SELECT `id`, `code_hash` FROM `user_recovery_codes`
             WHERE `user_id` = :user_id AND `used_at` IS NULL',
            ['user_id' => $userId],
        );

        return $rows;
    }

    /**
     * Consomme un code, à condition qu'il ne l'ait pas déjà été.
     *
     * La condition sur `used_at` est portée par la requête : deux requêtes
     * concurrentes ne peuvent pas consommer le même code, ce qu'une lecture
     * suivie d'une écriture ne garantirait pas.
     *
     * @return bool true si ce sont bien ces appels qui l'ont consommé.
     */
    public function consume(int $id): bool
    {
        return $this->connection->execute(
            'UPDATE `user_recovery_codes` SET `used_at` = NOW()
             WHERE `id` = :id AND `used_at` IS NULL',
            ['id' => $id],
        ) === 1;
    }

    public function countActiveFor(int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `user_recovery_codes`
             WHERE `user_id` = :user_id AND `used_at` IS NULL',
            ['user_id' => $userId],
        );
    }
}
