<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Connection;

/**
 * Événements et concours communautaires (table `events`).
 *
 * Les transitions de statut liées aux dates sont déduites à la lecture ;
 * seules les décisions explicites du staff — "cancelled", clôture avec
 * récompenses — sont stockées.
 */
final class EventRepository
{
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_ENDED = 'ended';

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Tous les événements, pour l'écran du staff.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->connection->select(
            'SELECT * FROM `events`
             ORDER BY `starts_at` DESC, `id` DESC'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->connection->selectOne(
            'SELECT * FROM `events` WHERE `id` = :id LIMIT 1',
            ['id' => $id],
        );
    }

    /**
     * Concours en cours de déroulement (dates courantes, non annulés).
     *
     * @return array<int, array<string, mixed>>
     */
    public function running(): array
    {
        return $this->connection->select(
            'SELECT * FROM `events`
             WHERE `status` <> :cancelled
               AND `starts_at` <= NOW()
               AND `ends_at` >= NOW()
             ORDER BY `ends_at` ASC, `id` ASC',
            ['cancelled' => self::STATUS_CANCELLED],
        );
    }

    /**
     * Concours à venir.
     *
     * @return array<int, array<string, mixed>>
     */
    public function upcoming(): array
    {
        return $this->connection->select(
            'SELECT * FROM `events`
             WHERE `status` <> :cancelled
               AND `starts_at` > NOW()
             ORDER BY `starts_at` ASC, `id` ASC',
            ['cancelled' => self::STATUS_CANCELLED],
        );
    }

    /**
     * Événements à clôturer : date de fin dépassée, récompenses pas encore
     * créditées, non annulés.
     *
     * @return array<int, array<string, mixed>>
     */
    public function awaitingClosure(): array
    {
        return $this->connection->select(
            'SELECT * FROM `events`
             WHERE `status` <> :cancelled
               AND `status` <> :ended
               AND `ends_at` < NOW()
             ORDER BY `ends_at` ASC, `id` ASC',
            ['cancelled' => self::STATUS_CANCELLED, 'ended' => self::STATUS_ENDED],
        );
    }

    /**
     * @param array{type: string, title: string, description: ?string, starts_at: string, ends_at: string, prize_first: ?float, prize_second: ?float, prize_third: ?float} $data
     */
    public function insert(array $data): int
    {
        $this->connection->execute(
            'INSERT INTO `events`
                (`type`, `title`, `description`, `starts_at`, `ends_at`, `prize_first`, `prize_second`, `prize_third`)
             VALUES
                (:type, :title, :description, :starts_at, :ends_at, :prize_first, :prize_second, :prize_third)',
            [
                'type' => $data['type'],
                'title' => $data['title'],
                'description' => $data['description'],
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'prize_first' => $data['prize_first'],
                'prize_second' => $data['prize_second'],
                'prize_third' => $data['prize_third'],
            ],
        );

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array{type: string, title: string, description: ?string, starts_at: string, ends_at: string, prize_first: ?float, prize_second: ?float, prize_third: ?float} $data
     */
    public function update(int $id, array $data): void
    {
        $this->connection->execute(
            'UPDATE `events`
             SET `type` = :type,
                 `title` = :title,
                 `description` = :description,
                 `starts_at` = :starts_at,
                 `ends_at` = :ends_at,
                 `prize_first` = :prize_first,
                 `prize_second` = :prize_second,
                 `prize_third` = :prize_third
             WHERE `id` = :id',
            [
                'id' => $id,
                'type' => $data['type'],
                'title' => $data['title'],
                'description' => $data['description'],
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'prize_first' => $data['prize_first'],
                'prize_second' => $data['prize_second'],
                'prize_third' => $data['prize_third'],
            ],
        );
    }

    public function delete(int $id): void
    {
        $this->connection->execute('DELETE FROM `events` WHERE `id` = :id', ['id' => $id]);
    }

    public function cancel(int $id): void
    {
        $this->connection->execute(
            'UPDATE `events` SET `status` = :status WHERE `id` = :id',
            ['id' => $id, 'status' => self::STATUS_CANCELLED],
        );
    }

    public function markEnded(int $id, string $rewardedAt): void
    {
        $this->connection->execute(
            'UPDATE `events`
             SET `status` = :status, `rewarded_at` = :rewarded
             WHERE `id` = :id',
            ['id' => $id, 'status' => self::STATUS_ENDED, 'rewarded' => $rewardedAt],
        );
    }

    /**
     * Classement par torrents publiés entre deux dates.
     *
     * @return array<int, array<string, mixed>>
     */
    public function topUploaders(string $startsAt, string $endsAt, int $limit): array
    {
        // Limite entière validée, interpolée directement : MySQL natif refuse
        // un paramètre de préparation dans LIMIT (EMULATE_PREPARES=false).
        return $this->connection->select(
            'SELECT t.`uploader_id` AS `user_id`, u.`username`, u.`avatar_path`,
                    COUNT(*) AS `value`
             FROM `torrents` t
             JOIN `users` u ON u.`id` = t.`uploader_id`
             WHERE t.`created_at` >= :debut AND t.`created_at` <= :fin
             GROUP BY t.`uploader_id`, u.`username`, u.`avatar_path`
             ORDER BY `value` DESC, u.`username` ASC
             LIMIT ' . max(1, $limit),
            ['debut' => $startsAt, 'fin' => $endsAt],
        );
    }

    /**
     * Classement par messages de forum écrits entre deux dates.
     *
     * @return array<int, array<string, mixed>>
     */
    public function topForumPosters(string $startsAt, string $endsAt, int $limit): array
    {
        // Limite entière validée, interpolée directement : MySQL natif refuse
        // un paramètre de préparation dans LIMIT (EMULATE_PREPARES=false).
        return $this->connection->select(
            'SELECT p.`author_id` AS `user_id`, u.`username`, u.`avatar_path`,
                    COUNT(*) AS `value`
             FROM `forum_posts` p
             JOIN `users` u ON u.`id` = p.`author_id`
             WHERE p.`created_at` >= :debut AND p.`created_at` <= :fin
             GROUP BY p.`author_id`, u.`username`, u.`avatar_path`
             ORDER BY `value` DESC, u.`username` ASC
             LIMIT ' . max(1, $limit),
            ['debut' => $startsAt, 'fin' => $endsAt],
        );
    }

    /**
     * Classement par commentaires de torrents écrits entre deux dates.
     *
     * @return array<int, array<string, mixed>>
     */
    public function topCommenters(string $startsAt, string $endsAt, int $limit): array
    {
        // Limite entière validée, interpolée directement : MySQL natif refuse
        // un paramètre de préparation dans LIMIT (EMULATE_PREPARES=false).
        return $this->connection->select(
            'SELECT c.`user_id`, u.`username`, u.`avatar_path`,
                    COUNT(*) AS `value`
             FROM `torrent_comments` c
             JOIN `users` u ON u.`id` = c.`user_id`
             WHERE c.`created_at` >= :debut AND c.`created_at` <= :fin
             GROUP BY c.`user_id`, u.`username`, u.`avatar_path`
             ORDER BY `value` DESC, u.`username` ASC
             LIMIT ' . max(1, $limit),
            ['debut' => $startsAt, 'fin' => $endsAt],
        );
    }

    /**
     * Classement par points bonus gagnés entre deux dates.
     *
     * @return array<int, array<string, mixed>>
     */
    public function topBonusEarners(string $startsAt, string $endsAt, int $limit): array
    {
        // Limite entière validée, interpolée directement : MySQL natif refuse
        // un paramètre de préparation dans LIMIT (EMULATE_PREPARES=false).
        return $this->connection->select(
            'SELECT b.`user_id`, u.`username`, u.`avatar_path`,
                    SUM(b.`delta`) AS `value`
             FROM `bonus_events` b
             JOIN `users` u ON u.`id` = b.`user_id`
             WHERE b.`delta` > 0
               AND b.`created_at` >= :debut AND b.`created_at` <= :fin
             GROUP BY b.`user_id`, u.`username`, u.`avatar_path`
             ORDER BY `value` DESC, u.`username` ASC
             LIMIT ' . max(1, $limit),
            ['debut' => $startsAt, 'fin' => $endsAt],
        );
    }
}
