<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Préférences d'un membre.
 *
 * Une ligne signifie un choix explicite ; son absence, le défaut du code.
 */
final class UserPreferenceRepository extends Repository
{
    protected string $table = 'user_preferences';

    /**
     * @return array<string, string>
     */
    public function allFor(int $userId): array
    {
        $rows = $this->connection->select(
            'SELECT `key`, `value` FROM `user_preferences` WHERE `user_id` = :user_id',
            ['user_id' => $userId],
        );

        $preferences = [];

        foreach ($rows as $row) {
            $preferences[(string) $row['key']] = (string) $row['value'];
        }

        return $preferences;
    }

    public function value(int $userId, string $key): ?string
    {
        $value = $this->connection->scalar(
            'SELECT `value` FROM `user_preferences` WHERE `user_id` = :user_id AND `key` = :key',
            ['user_id' => $userId, 'key' => $key],
        );

        return $value === null ? null : (string) $value;
    }

    public function set(int $userId, string $key, string $value): void
    {
        $this->connection->execute(
            'INSERT INTO `user_preferences` (`user_id`, `key`, `value`)
             VALUES (:user_id, :key, :value)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
            ['user_id' => $userId, 'key' => $key, 'value' => $value],
        );
    }
}
