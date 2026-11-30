<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Badges et attributions.
 *
 * Les critères vivent en base : ajouter un palier ne demande pas de
 * déploiement.
 */
final class BadgeRepository extends Repository
{
    protected string $table = 'badges';

    /**
     * Badges dont l'obtention est automatique.
     *
     * @return array<int, array<string, mixed>>
     */
    public function automatic(): array
    {
        return $this->connection->select(
            'SELECT * FROM `badges` WHERE `rule` IS NOT NULL ORDER BY `position`'
        );
    }

    /**
     * Badges d'un membre, dans l'ordre d'affichage.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forUser(int $userId): array
    {
        return $this->connection->select(
            'SELECT b.`slug`, b.`name`, b.`description`, b.`icon`, b.`color`, ub.`awarded_at`
             FROM `user_badges` ub
             JOIN `badges` b ON b.`id` = ub.`badge_id`
             WHERE ub.`user_id` = :user_id
             ORDER BY b.`position`',
            ['user_id' => $userId],
        );
    }

    /**
     * Catalogue complet des badges, avec le nombre d'attributions.
     *
     * L'écran de gestion a besoin de savoir ce qu'une suppression emporterait :
     * le compteur accompagne chaque ligne.
     *
     * @return array<int, array<string, mixed>>
     */
    public function catalogForAdmin(): array
    {
        return $this->connection->select(
            'SELECT b.`id`, b.`slug`, b.`name`, b.`description`, b.`icon`, b.`color`,
                    b.`rule`, b.`threshold`, b.`reward_points`, b.`position`,
                    (SELECT COUNT(*) FROM `user_badges` ub WHERE ub.`badge_id` = b.`id`) AS `award_count`
             FROM `badges` b
             ORDER BY b.`position`, b.`id`'
        );
    }

    /**
     * Catalogue complet des badges, dans l'ordre d'affichage.
     *
     * @return array<int, array<string, mixed>>
     */
    public function catalog(int $userId = 0): array
    {
        // La date d'obtention voyage avec le badge : sans elle, l'appelant sait
        // qu'un badge est acquis sans pouvoir dire quand, et la vue n'a plus
        // qu'une valeur absente à mettre en forme.
        return $this->connection->select(
            'SELECT b.`id`, b.`slug`, b.`name`, b.`description`, b.`icon`, b.`color`,
                    b.`rule`, b.`threshold`, b.`reward_points`, ub.`awarded_at`
             FROM `badges` b
             LEFT JOIN `user_badges` ub
                ON ub.`badge_id` = b.`id` AND ub.`user_id` = :user_id
             ORDER BY b.`position`',
            ['user_id' => $userId],
        );
    }

    /**
     * Attribue un badge, sans doublon possible.
     *
     * @return bool true si le badge vient d'être obtenu.
     */
    public function award(int $userId, int $badgeId): bool
    {
        return $this->connection->execute(
            'INSERT IGNORE INTO `user_badges` (`user_id`, `badge_id`) VALUES (:user_id, :badge_id)',
            ['user_id' => $userId, 'badge_id' => $badgeId],
        ) > 0;
    }

    /**
     * Badge désigné par son slug.
     *
     * Les badges sans règle automatique (`rule = NULL`, comme les paliers de
     * donateur) n'ont pas d'identifiant connu du code : ils se retrouvent par
     * leur slug, seul repère stable d'une base à l'autre.
     *
     * @return array<string, mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        return $this->connection->selectOne(
            'SELECT * FROM `badges` WHERE `slug` = :slug LIMIT 1',
            ['slug' => $slug],
        );
    }

    /**
     * Le slug est-il déjà pris par un autre badge ?
     */
    public function slugExists(string $slug, int $exceptId = 0): bool
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `badges` WHERE `slug` = :slug AND `id` <> :except',
            ['slug' => $slug, 'except' => $exceptId],
        ) > 0;
    }

    /**
     * Combien de membres portent ce badge ?
     */
    public function countAwards(int $badgeId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `user_badges` WHERE `badge_id` = :badge_id',
            ['badge_id' => $badgeId],
        );
    }

    /**
     * Identifiants des badges déjà obtenus.
     *
     * @return array<int, int>
     */
    public function ownedIds(int $userId): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['badge_id'],
            $this->connection->select(
                'SELECT `badge_id` FROM `user_badges` WHERE `user_id` = :user_id',
                ['user_id' => $userId],
            ),
        );
    }
}
