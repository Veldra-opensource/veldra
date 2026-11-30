<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Mises sous silence temporaires dans le chat global.
 */
final class ChatMuteRepository extends Repository
{
    protected string $table = 'chat_mutes';

    /**
     * Fin du silence en cours, ou null si le membre peut écrire.
     */
    public function activeUntil(int $userId): ?string
    {
        $fin = $this->connection->scalar(
            'SELECT `muted_until` FROM `chat_mutes` WHERE `user_id` = :user AND `muted_until` > NOW()',
            ['user' => $userId],
        );

        return $fin === null ? null : (string) $fin;
    }

    public function mute(int $userId, int $hours): string
    {
        $this->connection->execute(
            'INSERT INTO `chat_mutes` (`user_id`, `muted_until`)
             VALUES (:user, DATE_ADD(NOW(), INTERVAL :hours HOUR))
             ON DUPLICATE KEY UPDATE `muted_until` = DATE_ADD(NOW(), INTERVAL :hours2 HOUR)',
            ['user' => $userId, 'hours' => $hours, 'hours2' => $hours],
        );

        return (string) $this->activeUntil($userId);
    }

    public function unmute(int $userId): void
    {
        $this->connection->execute('DELETE FROM `chat_mutes` WHERE `user_id` = :user', ['user' => $userId]);
    }

    /**
     * @return int Silences échus effacés.
     */
    public function purgeExpired(): int
    {
        return $this->connection->execute('DELETE FROM `chat_mutes` WHERE `muted_until` <= NOW()');
    }
}
