<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Réactions rapides sur les messages du chat global.
 */
final class ChatReactionRepository extends Repository
{
    protected string $table = 'chat_reactions';

    /**
     * Ajoute la réaction, ou la retire si le membre l'avait déjà posée.
     *
     * @return bool true si la réaction est désormais posée.
     */
    public function toggle(int $messageId, int $userId, string $emoji): bool
    {
        $params = ['message' => $messageId, 'user' => $userId, 'emoji' => $emoji];

        $retirees = $this->connection->execute(
            'DELETE FROM `chat_reactions` WHERE `message_id` = :message AND `user_id` = :user AND `emoji` = :emoji',
            $params,
        );

        if ($retirees > 0) {
            return false;
        }

        $this->connection->execute(
            'INSERT IGNORE INTO `chat_reactions` (`message_id`, `user_id`, `emoji`) VALUES (:message, :user, :emoji)',
            $params,
        );

        return true;
    }

    /**
     * Réactions de plusieurs messages : compte par emoji, et si le membre en
     * fait partie.
     *
     * @param array<int, int> $messageIds
     * @return array<int, list<array{emoji: string, count: int, mine: bool}>>
     */
    public function summaryFor(array $messageIds, int $userId): array
    {
        $messageIds = array_values(array_unique(array_filter(array_map('intval', $messageIds))));

        if ($messageIds === []) {
            return [];
        }

        $marqueurs = [];
        $params = ['user' => $userId];

        foreach ($messageIds as $i => $id) {
            $marqueurs[] = ':m' . $i;
            $params['m' . $i] = $id;
        }

        $lignes = $this->connection->select(
            'SELECT `message_id`, `emoji`, COUNT(*) AS `total`, MAX(`user_id` = :user) AS `mine`
             FROM `chat_reactions`
             WHERE `message_id` IN (' . implode(', ', $marqueurs) . ')
             GROUP BY `message_id`, `emoji`
             ORDER BY MIN(`emoji`)',
            $params,
        );

        $resume = [];

        foreach ($lignes as $ligne) {
            $resume[(int) $ligne['message_id']][] = [
                'emoji' => (string) $ligne['emoji'],
                'count' => (int) $ligne['total'],
                'mine' => (int) $ligne['mine'] === 1,
            ];
        }

        return $resume;
    }
}
