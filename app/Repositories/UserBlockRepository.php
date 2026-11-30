<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Blocages entre membres.
 *
 * Le blocage est unilatéral : A peut bloquer B sans que B ne bloque A. Mais
 * l'envoi est refusé dans les deux sens dès qu'un blocage existe — sinon le
 * bloqué garderait un moyen d'atteindre celui qui l'a écarté.
 */
final class UserBlockRepository extends Repository
{
    protected string $table = 'user_blocks';

    public function block(int $userId, int $blockedId): bool
    {
        return $this->connection->execute(
            'INSERT IGNORE INTO `user_blocks` (`user_id`, `blocked_id`) VALUES (:user_id, :blocked_id)',
            ['user_id' => $userId, 'blocked_id' => $blockedId],
        ) > 0;
    }

    public function unblock(int $userId, int $blockedId): void
    {
        $this->connection->execute(
            'DELETE FROM `user_blocks` WHERE `user_id` = :user_id AND `blocked_id` = :blocked_id',
            ['user_id' => $userId, 'blocked_id' => $blockedId],
        );
    }

    /**
     * Un blocage existe-t-il dans un sens ou dans l'autre ?
     */
    public function blockedBetween(int $a, int $b): bool
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `user_blocks`
             WHERE (`user_id` = :a1 AND `blocked_id` = :b1)
                OR (`user_id` = :b2 AND `blocked_id` = :a2)',
            ['a1' => $a, 'b1' => $b, 'b2' => $b, 'a2' => $a],
        ) > 0;
    }

    /**
     * Membres bloqués par un compte, pour ses réglages.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listFor(int $userId): array
    {
        return $this->connection->select(
            'SELECT b.`blocked_id`, u.`username`, u.`avatar_path`, b.`created_at`
             FROM `user_blocks` b
             JOIN `users` u ON u.`id` = b.`blocked_id`
             WHERE b.`user_id` = :user_id
             ORDER BY u.`username`',
            ['user_id' => $userId],
        );
    }
}
