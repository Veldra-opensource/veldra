<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Connection;

/**
 * Registre de l'upload crédité (table `upload_credits`).
 *
 * Chaque ajout au compteur `credited_upload` y laisse une ligne datée : la
 * page du ratio peut ainsi dire ce qui a donné du ratio, et quand.
 */
final class UploadCreditRepository
{
    public const SOURCE_SIGNUP = 'signup';
    public const SOURCE_SHOP = 'shop';
    public const SOURCE_MOBILE_WHEEL = 'mobile_wheel';

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function add(int $userId, int $bytes, string $source, ?float $points = null): void
    {
        $this->connection->execute(
            'INSERT INTO `upload_credits` (`user_id`, `bytes`, `source`, `points`)
             VALUES (:user_id, :bytes, :source, :points)',
            ['user_id' => $userId, 'bytes' => $bytes, 'source' => $source, 'points' => $points],
        );
    }

    /**
     * @return array<int, array{bytes: int, source: string, points: float|null, created_at: string}>
     */
    public function forUser(int $userId): array
    {
        $rows = $this->connection->select(
            'SELECT `bytes`, `source`, `points`, `created_at`
             FROM `upload_credits`
             WHERE `user_id` = :user_id
             ORDER BY `created_at` DESC, `id` DESC',
            ['user_id' => $userId],
        );

        return array_map(static fn (array $row): array => [
            'bytes' => (int) $row['bytes'],
            'source' => (string) $row['source'],
            'points' => $row['points'] !== null ? (float) $row['points'] : null,
            'created_at' => (string) $row['created_at'],
        ], $rows);
    }
}
