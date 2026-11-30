<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Repository;
use AtlasTorrent\Services\EncryptionService;

/**
 * Messages du chat interne du staff, chiffrés au repos.
 *
 * Le contenu est chiffré en AES-256-GCM avant l'écriture et déchiffré
 * à la lecture. Les données de présence et de lecture sont gérées ici
 * pour regrouper toute la logique chat dans un seul endroit.
 */
final class StaffMessageRepository extends Repository
{
    protected string $table = 'staff_messages';

    public function __construct(
        Connection $connection,
        private readonly EncryptionService $encryption,
    ) {
        parent::__construct($connection);
    }

    /* ── Messages ─────────────────────────────────────────────────────────── */

    public function recent(int $limit, int $before = 0): array
    {
        $sql = 'SELECT m.`id`, m.`author_id`, m.`content`, m.`created_at`, u.`username` AS `author_name`
                FROM `staff_messages` m
                JOIN `users` u ON u.`id` = m.`author_id`';

        $params = [];
        if ($before > 0) {
            $sql .= ' WHERE m.`id` < :before';
            $params['before'] = $before;
        }

        $sql .= ' ORDER BY m.`created_at` DESC, m.`id` DESC LIMIT ' . max(1, $limit);

        $rows = $this->connection->select($sql, $params);
        foreach ($rows as &$row) {
            $row['content'] = $this->encryption->tryDecrypt((string) ($row['content'] ?? ''));
        }
        unset($row);

        return array_reverse($rows);
    }

    public function since(int $lastId): array
    {
        $rows = $this->connection->select(
            'SELECT m.`id`, m.`author_id`, m.`content`, m.`created_at`,
                    u.`username` AS `author_name`
             FROM `staff_messages` m
             JOIN `users` u ON u.`id` = m.`author_id`
             WHERE m.`id` > :id
             ORDER BY m.`id` ASC',
            ['id' => $lastId],
        );

        foreach ($rows as &$row) {
            $row['content'] = $this->encryption->tryDecrypt((string) ($row['content'] ?? ''));
        }
        unset($row);

        return $rows;
    }

    public function add(int $authorId, string $content): int
    {
        $this->connection->execute(
            'INSERT INTO `staff_messages` (`author_id`, `content`)
             VALUES (:author_id, :content)',
            [
                'author_id' => $authorId,
                'content' => $this->encryption->encrypt(mb_substr($content, 0, 2000)),
            ],
        );

        return (int) $this->connection->lastInsertId();
    }

    public function deleteOwned(int $messageId, int $authorId): bool
    {
        return $this->connection->execute(
            'DELETE FROM `staff_messages` WHERE `id` = :id AND `author_id` = :author',
            ['id' => $messageId, 'author' => $authorId],
        ) > 0;
    }

    public function deleteById(int $messageId): int
    {
        return $this->connection->execute(
            'DELETE FROM `staff_messages` WHERE `id` = :id',
            ['id' => $messageId],
        );
    }

    public function search(string $query, int $limit): array
    {
        $rows = $this->connection->select(
            'SELECT m.`id`, m.`author_id`, m.`content`, m.`created_at`,
                    u.`username` AS `author_name`
             FROM `staff_messages` m
             JOIN `users` u ON u.`id` = m.`author_id`
             ORDER BY m.`created_at` DESC, m.`id` DESC
             LIMIT ' . max(1, $limit),
        );

        $decrypted = [];
        foreach ($rows as $row) {
            $row['content'] = $this->encryption->tryDecrypt((string) ($row['content'] ?? ''));
            if ($query === '' || mb_stripos($row['content'], $query) !== false) {
                $decrypted[] = $row;
                if (count($decrypted) >= $limit) {
                    break;
                }
            }
        }

        return $decrypted;
    }

    public function latestId(): int
    {
        $result = $this->connection->select('SELECT MAX(`id`) AS `mid` FROM `staff_messages`');
        return (int) ($result[0]['mid'] ?? 0);
    }

    /* ── Présence ─────────────────────────────────────────────────────────── */

    public function touchPresence(int $userId): void
    {
        $this->connection->execute(
            'INSERT INTO `staff_chat_presence` (`user_id`, `last_seen_at`)
             VALUES (:uid, NOW())
             ON DUPLICATE KEY UPDATE `last_seen_at` = NOW()',
            ['uid' => $userId],
        );
    }

    public function setTyping(int $userId, bool $typing): void
    {
        $this->connection->execute(
            'INSERT INTO `staff_chat_presence` (`user_id`, `last_seen_at`, `typing_at`)
             VALUES (:uid, NOW(), :tat)
             ON DUPLICATE KEY UPDATE
                `last_seen_at` = NOW(),
                `typing_at` = :tat2',
            [
                'uid' => $userId,
                'tat' => $typing ? date('Y-m-d H:i:s') : null,
                'tat2' => $typing ? date('Y-m-d H:i:s') : null,
            ],
        );
    }

    public function onlineUsers(int $timeoutSeconds = 60): array
    {
        $rows = $this->connection->select(
            'SELECT p.`user_id`, u.`username`, p.`last_seen_at`, p.`typing_at`,
                    (p.`typing_at` IS NOT NULL
                     AND p.`typing_at` >= DATE_SUB(NOW(), INTERVAL 5 SECOND)) AS `is_typing`
             FROM `staff_chat_presence` p
             JOIN `users` u ON u.`id` = p.`user_id`
             WHERE p.`last_seen_at` >= DATE_SUB(NOW(), INTERVAL :timeout SECOND)
             ORDER BY u.`username` ASC',
            ['timeout' => $timeoutSeconds],
        );

        $online = [];
        foreach ($rows as $row) {
            $online[] = [
                'id' => (int) $row['user_id'],
                'username' => $row['username'],
                'last_seen_at' => $row['last_seen_at'],
                'is_typing' => (int) ($row['is_typing'] ?? 0) === 1,
            ];
        }

        return $online;
    }

    public function purgePresence(int $timeoutSeconds = 120): int
    {
        return $this->connection->execute(
            'DELETE FROM `staff_chat_presence`
             WHERE `last_seen_at` < DATE_SUB(NOW(), INTERVAL :timeout SECOND)',
            ['timeout' => $timeoutSeconds],
        );
    }

    /* ── Lectures ─────────────────────────────────────────────────────────── */

    public function markRead(int $userId, int $messageId): void
    {
        $this->connection->execute(
            'INSERT INTO `staff_chat_read` (`user_id`, `last_read_id`)
             VALUES (:uid, :mid)
             ON DUPLICATE KEY UPDATE `last_read_id` = GREATEST(`last_read_id`, :mid2)',
            ['uid' => $userId, 'mid' => $messageId, 'mid2' => $messageId],
        );
    }

    public function readersOf(int $messageId): array
    {
        $rows = $this->connection->select(
            'SELECT u.`username`
             FROM `staff_chat_read` r
             JOIN `users` u ON u.`id` = r.`user_id`
             WHERE r.`last_read_id` >= :mid',
            ['mid' => $messageId],
        );

        return array_column($rows, 'username');
    }

    public function lastReadId(int $userId): int
    {
        $rows = $this->connection->select(
            'SELECT `last_read_id` FROM `staff_chat_read` WHERE `user_id` = :uid',
            ['uid' => $userId],
        );

        return (int) ($rows[0]['last_read_id'] ?? 0);
    }

    /* ── Pièces jointes ──────────────────────────────────────────────────── */

    public function addAttachment(int $messageId, array $image): int
    {
        $this->connection->execute(
            'INSERT INTO `staff_chat_attachments`
                (`message_id`, `filename`, `width`, `height`, `size_bytes`)
             VALUES (:mid, :fn, :w, :h, :sz)',
            [
                'mid' => $messageId,
                'fn' => (string) ($image['filename'] ?? ''),
                'w' => (int) ($image['width'] ?? 0),
                'h' => (int) ($image['height'] ?? 0),
                'sz' => (int) ($image['size_bytes'] ?? 0),
            ],
        );

        return (int) $this->connection->lastInsertId();
    }

    public function attachmentsForMessage(int $messageId): array
    {
        return $this->connection->select(
            'SELECT `id`, `filename`, `width`, `height`, `size_bytes`
             FROM `staff_chat_attachments`
             WHERE `message_id` = :mid
             ORDER BY `id` ASC',
            ['mid' => $messageId],
        );
    }

    public function attachmentsForMessages(array $messageIds): array
    {
        if ($messageIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($messageIds), '?'));
        $rows = $this->connection->select(
            'SELECT `message_id`, `filename`, `width`, `height`
             FROM `staff_chat_attachments`
             WHERE `message_id` IN (' . $placeholders . ')
             ORDER BY `id` ASC',
            $messageIds,
        );

        $grouped = [];
        foreach ($rows as $row) {
            $mid = (int) $row['message_id'];
            $grouped[$mid][] = $row;
        }

        return $grouped;
    }

    public function findAttachmentByFilename(string $filename): ?array
    {
        $rows = $this->connection->select(
            'SELECT `id`, `message_id`, `filename`
             FROM `staff_chat_attachments`
             WHERE `filename` = :fn
             LIMIT 1',
            ['fn' => $filename],
        );

        return $rows[0] ?? null;
    }

    /* ── Purge rétention ─────────────────────────────────────────────────── */

    public function olderThan(int $days): array
    {
        return $this->connection->select(
            'SELECT `id`, `created_at`
             FROM `staff_messages`
             WHERE `created_at` < DATE_SUB(NOW(), INTERVAL :days DAY)',
            ['days' => $days],
        );
    }
}
