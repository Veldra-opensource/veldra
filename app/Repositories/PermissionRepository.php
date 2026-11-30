<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Résolution des permissions effectives.
 *
 * Une permission peut venir du rôle principal, d'un rôle secondaire, ou d'une
 * attribution individuelle. Un refus individuel (`granted = 0`) l'emporte sur
 * tout le reste : c'est le seul moyen de retirer un droit à un compte précis
 * sans lui retirer son rôle.
 */
final class PermissionRepository extends Repository
{
    protected string $table = 'permissions';

    /**
     * Noms des permissions effectives d'un utilisateur.
     *
     * @return array<int, string>
     */
    public function effectiveFor(int $userId): array
    {
        // Le Propriétaire détient toutes les permissions par nature
        // (DATABASE.md) : pas d'attribution explicite en base, ce qui évite
        // de devoir resynchroniser à chaque ajout de permission.
        $ownerRole = $this->connection->selectOne(
            'SELECT r.`id` FROM `roles` r
             JOIN `users` u ON u.`primary_role_id` = r.`id`
             WHERE u.`id` = :u AND r.`name` = "owner"',
            ['u' => $userId],
        );

        if ($ownerRole !== null) {
            $all = $this->connection->select('SELECT `name` FROM `permissions`');

            return array_map(static fn (array $row): string => (string) $row['name'], $all);
        }

        $granted = $this->connection->select(
            'SELECT DISTINCT p.`name`
             FROM `permissions` p
             WHERE p.`id` IN (
                 -- via le rôle principal
                 SELECT rp.`permission_id`
                 FROM `role_permissions` rp
                 JOIN `users` u ON u.`primary_role_id` = rp.`role_id`
                 WHERE u.`id` = :u1

                 UNION

                 -- via les rôles secondaires non expirés
                 SELECT rp.`permission_id`
                 FROM `role_permissions` rp
                 JOIN `user_roles` ur ON ur.`role_id` = rp.`role_id`
                 WHERE ur.`user_id` = :u2
                   AND (ur.`expires_at` IS NULL OR ur.`expires_at` > NOW())

                 UNION

                 -- accordées individuellement
                 SELECT up.`permission_id`
                 FROM `user_permissions` up
                 WHERE up.`user_id` = :u3
                   AND up.`granted` = 1
                   AND (up.`expires_at` IS NULL OR up.`expires_at` > NOW())
             )
             AND p.`id` NOT IN (
                 -- refus individuel explicite : prioritaire sur toute source
                 SELECT up.`permission_id`
                 FROM `user_permissions` up
                 WHERE up.`user_id` = :u4
                   AND up.`granted` = 0
                   AND (up.`expires_at` IS NULL OR up.`expires_at` > NOW())
             )',
            ['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'u4' => $userId],
        );

        return array_map(static fn (array $row): string => (string) $row['name'], $granted);
    }

    /**
     * Identifiants des membres détenant une permission effective.
     *
     * Le miroir de `effectiveFor` : là où il liste les droits d'un compte,
     * celui-ci liste les comptes d'un droit. Sert aux diffusions ciblées
     * (notifier le staff d'un signalement, par exemple). Les mêmes sources
     * s'appliquent — rôle principal, rôles secondaires, attribution directe,
     * Propriétaire — et les refus individuels sont tout aussi prioritaires.
     *
     * @return array<int, int>
     */
    public function userIdsWith(string $permission): array
    {
        $rows = $this->connection->select(
            'SELECT DISTINCT u.`id`
             FROM `users` u
             WHERE u.`id` IN (
                 -- le Propriétaire détient tout par nature
                 SELECT uo.`id`
                 FROM `users` uo
                 JOIN `roles` r ON r.`id` = uo.`primary_role_id`
                 WHERE r.`name` = "owner"

                 UNION

                 -- via le rôle principal
                 SELECT u1.`id`
                 FROM `users` u1
                 JOIN `role_permissions` rp ON rp.`role_id` = u1.`primary_role_id`
                 JOIN `permissions` p ON p.`id` = rp.`permission_id`
                 WHERE p.`name` = :perm1

                 UNION

                 -- via les rôles secondaires non expirés
                 SELECT ur.`user_id`
                 FROM `user_roles` ur
                 JOIN `role_permissions` rp ON rp.`role_id` = ur.`role_id`
                 JOIN `permissions` p ON p.`id` = rp.`permission_id`
                 WHERE p.`name` = :perm2
                   AND (ur.`expires_at` IS NULL OR ur.`expires_at` > NOW())

                 UNION

                 -- accordées individuellement
                 SELECT up.`user_id`
                 FROM `user_permissions` up
                 JOIN `permissions` p ON p.`id` = up.`permission_id`
                 WHERE p.`name` = :perm3
                   AND up.`granted` = 1
                   AND (up.`expires_at` IS NULL OR up.`expires_at` > NOW())
             )
             AND u.`id` NOT IN (
                 -- refus individuel explicite : prioritaire sur toute source
                 SELECT upx.`user_id`
                 FROM `user_permissions` upx
                 JOIN `permissions` px ON px.`id` = upx.`permission_id`
                 WHERE px.`name` = :perm4
                   AND upx.`granted` = 0
                   AND (upx.`expires_at` IS NULL OR upx.`expires_at` > NOW())
             )',
            ['perm1' => $permission, 'perm2' => $permission, 'perm3' => $permission, 'perm4' => $permission],
        );

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    /**
     * Permissions d'un rôle, pour le visiteur non connecté notamment.
     *
     * @return array<int, string>
     */
    public function forRole(string $roleName): array
    {
        $rows = $this->connection->select(
            'SELECT p.`name`
             FROM `permissions` p
             JOIN `role_permissions` rp ON rp.`permission_id` = p.`id`
             JOIN `roles` r ON r.`id` = rp.`role_id`
             WHERE r.`name` = :r',
            ['r' => $roleName],
        );

        return array_map(static fn (array $row): string => (string) $row['name'], $rows);
    }

    /**
     * Toutes les permissions, regroupées par module.
     *
     * Le regroupement appartient ici et non à l'écran : la matrice et l'éditeur
     * de rôle en avaient chacun leur copie.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function groupedByModule(): array
    {
        $parModule = [];

        foreach (
            $this->connection->select(
                'SELECT `id`, `name`, `description`, `module` FROM `permissions` ORDER BY `module`, `name`'
            ) as $permission
        ) {
            $parModule[(string) $permission['module']][] = $permission;
        }

        return $parModule;
    }

    /**
     * Toute la matrice en un aller : [role_id][permission_id] => true.
     *
     * Une requête par case en ferait plusieurs centaines.
     *
     * @return array<int, array<int, true>>
     */
    public function matrix(): array
    {
        $accordees = [];

        foreach ($this->connection->select('SELECT `role_id`, `permission_id` FROM `role_permissions`') as $lien) {
            $accordees[(int) $lien['role_id']][(int) $lien['permission_id']] = true;
        }

        return $accordees;
    }

    /**
     * Noms des permissions accordées à un rôle.
     *
     * @return array<int, string>
     */
    public function namesForRoleId(int $roleId): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['name'],
            $this->connection->select(
                'SELECT p.`name`
                 FROM `role_permissions` rp
                 JOIN `permissions` p ON p.`id` = rp.`permission_id`
                 WHERE rp.`role_id` = :id',
                ['id' => $roleId],
            ),
        );
    }

    /**
     * Remplace d'un bloc les permissions d'un rôle.
     *
     * Tout ou rien : une suppression validée sans son réinsertion laisserait
     * le rôle sans aucun droit.
     *
     * @param array<int, string> $names
     */
    public function replaceForRole(int $roleId, array $names): void
    {
        $this->connection->transaction(function () use ($roleId, $names): void {
            $this->connection->execute(
                'DELETE FROM `role_permissions` WHERE `role_id` = :id',
                ['id' => $roleId],
            );

            foreach ($names as $nom) {
                $this->connection->execute(
                    'INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
                     SELECT :id, p.`id` FROM `permissions` p WHERE p.`name` = :nom',
                    ['id' => $roleId, 'nom' => $nom],
                );
            }
        });
    }
}
