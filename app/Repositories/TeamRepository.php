<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Teams et leur composition.
 *
 * Une team vit avec ses membres : le rattachement est géré ici, la
 * suppression d'une team (ON DELETE CASCADE) emporte sa composition mais
 * jamais ses torrents (ON DELETE SET NULL).
 */
final class TeamRepository extends Repository
{
    protected string $table = 'teams';

    /**
     * Toutes les teams, avec la taille et le responsable.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allWithCounts(): array
    {
        return $this->connection->select(
            'SELECT t.`id`, t.`name`, t.`slug`, t.`description`, t.`color`, t.`animation`,
                    t.`publish_direct`, t.`created_at`,
                    COUNT(DISTINCT m.`user_id`) AS `member_count`,
                    (SELECT COUNT(*) FROM `torrents` tr
                     WHERE tr.`team_id` = t.`id` AND tr.`status` = \'active\') AS `torrent_count`,
                    (SELECT u.`username` FROM `team_members` lm
                     JOIN `users` u ON u.`id` = lm.`user_id`
                     WHERE lm.`team_id` = t.`id` AND lm.`role` = \'leader\'
                     ORDER BY lm.`joined_at` LIMIT 1) AS `leader_name`
             FROM `teams` t
             LEFT JOIN `team_members` m ON m.`team_id` = t.`id`
             GROUP BY t.`id`
             ORDER BY t.`name` ASC'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        return $this->findBy(['slug' => $slug]);
    }

    public function slugExists(string $slug): bool
    {
        return $this->exists(['slug' => $slug]);
    }

    /**
     * Crée la team et en nomme l'auteur responsable.
     */
    public function create(string $name, string $slug, ?string $description, ?string $color, int $createdBy, ?string $animation = null): int
    {
        $teamId = $this->insert([
            'name' => $name,
            'slug' => $slug,
            'description' => $description,
            'color' => $color,
            'animation' => $animation,
            'created_by' => $createdBy,
        ]);

        $this->addMember($teamId, $createdBy, 'leader');

        return $teamId;
    }

    /**
     * Membres d'une team, responsable en tête.
     *
     * @return array<int, array<string, mixed>>
     */
    public function members(int $teamId): array
    {
        return $this->connection->select(
            'SELECT m.`role`, m.`joined_at`,
                    u.`id`, u.`username`, u.`avatar_path`, u.`level`, u.`reputation`
             FROM `team_members` m
             JOIN `users` u ON u.`id` = m.`user_id`
             WHERE m.`team_id` = :team_id
             ORDER BY (m.`role` = \'leader\') DESC, m.`joined_at` ASC',
            ['team_id' => $teamId],
        );
    }

    /**
     * Cette team publie-t-elle sans passer par la file de validation ?
     */
    public function publishesDirectly(int $teamId): bool
    {
        return (bool) $this->connection->scalar(
            'SELECT `publish_direct` FROM `teams` WHERE `id` = :id',
            ['id' => $teamId],
        );
    }

    public function setPublishDirect(int $teamId, bool $publishDirect): void
    {
        $this->connection->execute(
            'UPDATE `teams` SET `publish_direct` = :publish_direct WHERE `id` = :id',
            ['publish_direct' => $publishDirect ? 1 : 0, 'id' => $teamId],
        );
    }

    /**
     * Fait de ce membre le responsable de la team ; l'ancien responsable
     * redevient membre simple. Suppose que `$userId` est déjà membre.
     */
    public function setLeader(int $teamId, int $userId): void
    {
        $this->connection->execute(
            'UPDATE `team_members` SET `role` = \'member\' WHERE `team_id` = :team_id AND `role` = \'leader\'',
            ['team_id' => $teamId],
        );

        $this->connection->execute(
            'UPDATE `team_members` SET `role` = \'leader\' WHERE `team_id` = :team_id AND `user_id` = :user_id',
            ['team_id' => $teamId, 'user_id' => $userId],
        );
    }

    /**
     * Responsable actuel, s'il y en a un.
     */
    public function leaderId(int $teamId): ?int
    {
        $id = $this->connection->scalar(
            'SELECT `user_id` FROM `team_members`
             WHERE `team_id` = :team_id AND `role` = \'leader\'
             ORDER BY `joined_at` LIMIT 1',
            ['team_id' => $teamId],
        );

        return $id === null || $id === false ? null : (int) $id;
    }

    /**
     * Nombre de membres d'une team.
     */
    public function memberCount(int $teamId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `team_members` WHERE `team_id` = :team_id',
            ['team_id' => $teamId],
        );
    }

    public function isMember(int $teamId, int $userId): bool
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `team_members` WHERE `team_id` = :team_id AND `user_id` = :user_id',
            ['team_id' => $teamId, 'user_id' => $userId],
        ) > 0;
    }

    /**
     * Seul le responsable peut modifier la team.
     */
    public function isLeader(int $teamId, int $userId): bool
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `team_members`
             WHERE `team_id` = :team_id AND `user_id` = :user_id AND `role` = \'leader\'',
            ['team_id' => $teamId, 'user_id' => $userId],
        ) > 0;
    }

    /**
     * Personnalisation par le responsable : nom, présentation, couleur,
     * animation. Le slug reste l'identité de la team dans les URL.
     *
     * Nommée `updateProfile` et non `update` : le dépôt de base expose déjà
     * `update(int $id, array $attributes): int`, et redéfinir ce nom avec une
     * autre signature est un fatal error au chargement de la classe.
     */
    public function updateProfile(
        int $teamId,
        string $name,
        ?string $description,
        ?string $color,
        ?string $animation,
    ): void
    {
        $this->connection->execute(
            'UPDATE `teams`
             SET `name` = :name, `description` = :description,
                 `color` = :color, `animation` = :animation
             WHERE `id` = :id',
            [
                'name' => $name,
                'description' => $description,
                'color' => $color,
                'animation' => $animation,
                'id' => $teamId,
            ],
        );
    }

    /**
     * Teams auxquelles ce membre appartient.
     *
     * Sert au formulaire de publication : on ne peut attribuer une release
     * qu'à une team dont on fait partie.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forMember(int $userId): array
    {
        return $this->connection->select(
            'SELECT t.`id`, t.`name`, t.`slug`, t.`color`, tm.`role`
             FROM `team_members` tm
             JOIN `teams` t ON t.`id` = tm.`team_id`
             WHERE tm.`user_id` = :user_id
             ORDER BY t.`name`',
            ['user_id' => $userId],
        );
    }

    public function addMember(int $teamId, int $userId, string $role = 'member'): void
    {
        $this->connection->execute(
            'INSERT IGNORE INTO `team_members` (`team_id`, `user_id`, `role`)
             VALUES (:team_id, :user_id, :role)',
            ['team_id' => $teamId, 'user_id' => $userId, 'role' => $role],
        );
    }

    public function removeMember(int $teamId, int $userId): void
    {
        $this->connection->execute(
            'DELETE FROM `team_members` WHERE `team_id` = :team_id AND `user_id` = :user_id',
            ['team_id' => $teamId, 'user_id' => $userId],
        );
    }
}
