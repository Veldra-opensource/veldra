<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Connection;

/**
 * Objectifs proposés aux membres (table `goals`).
 *
 * Simple dépôt : la progression est calculée par GoalService à la lecture.
 */
final class GoalRepository
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Tous les objectifs, pour l'écran du staff.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->connection->select(
            'SELECT * FROM `goals`
             ORDER BY `is_active` DESC, `sort_order` ASC, `id` DESC'
        );
    }

    /**
     * Objectifs actifs, pour le tableau de bord des membres.
     *
     * @return array<int, array<string, mixed>>
     */
    public function active(): array
    {
        return $this->connection->select(
            'SELECT * FROM `goals`
             WHERE `is_active` = 1
             ORDER BY `sort_order` ASC, `id` ASC'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->connection->selectOne(
            'SELECT * FROM `goals` WHERE `id` = :id LIMIT 1',
            ['id' => $id],
        );
    }

    /**
     * @param array{title: string, description: ?string, metric: string, target: float, period: string, bonus_points: ?float, is_active: bool, sort_order: int} $data
     */
    public function insert(array $data): int
    {
        $this->connection->execute(
            'INSERT INTO `goals`
                (`title`, `description`, `metric`, `target`, `period`, `bonus_points`, `is_active`, `sort_order`)
             VALUES
                (:title, :description, :metric, :target, :period, :bonus_points, :is_active, :sort_order)',
            [
                'title' => $data['title'],
                'description' => $data['description'],
                'metric' => $data['metric'],
                'target' => $data['target'],
                'period' => $data['period'],
                'bonus_points' => $data['bonus_points'],
                'is_active' => $data['is_active'] ? 1 : 0,
                'sort_order' => $data['sort_order'],
            ],
        );

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array{title: string, description: ?string, metric: string, target: float, period: string, bonus_points: ?float, is_active: bool, sort_order: int} $data
     */
    public function update(int $id, array $data): void
    {
        $this->connection->execute(
            'UPDATE `goals`
             SET `title` = :title,
                 `description` = :description,
                 `metric` = :metric,
                 `target` = :target,
                 `period` = :period,
                 `bonus_points` = :bonus_points,
                 `is_active` = :is_active,
                 `sort_order` = :sort_order
             WHERE `id` = :id',
            [
                'id' => $id,
                'title' => $data['title'],
                'description' => $data['description'],
                'metric' => $data['metric'],
                'target' => $data['target'],
                'period' => $data['period'],
                'bonus_points' => $data['bonus_points'],
                'is_active' => $data['is_active'] ? 1 : 0,
                'sort_order' => $data['sort_order'],
            ],
        );
    }

    public function delete(int $id): void
    {
        $this->connection->execute('DELETE FROM `goals` WHERE `id` = :id', ['id' => $id]);
    }

    public function setActive(int $id, bool $active): void
    {
        $this->connection->execute(
            'UPDATE `goals` SET `is_active` = :active WHERE `id` = :id',
            ['id' => $id, 'active' => $active ? 1 : 0],
        );
    }

    /**
     * Compte les lignes d'une table d'activité pour un membre, depuis une date
     * facultative. Table et colonne viennent toujours du code.
     */
    public function countActivitySince(string $table, string $column, int $userId, ?string $since): int
    {
        $sql = "SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = :user";
        $bindings = ['user' => $userId];

        if ($since !== null) {
            $sql .= ' AND `created_at` >= :since';
            $bindings['since'] = $since;
        }

        return (int) $this->connection->scalar($sql, $bindings);
    }
}
