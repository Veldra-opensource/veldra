<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Accès aux rôles.
 *
 * Les rôles vivent en base et non dans le code (DATABASE.md) : ils sont
 * résolus par nom, jamais par identifiant codé en dur.
 */
final class RoleRepository extends Repository
{
    protected string $table = 'roles';

    /**
     * @return array<string, mixed>|null
     */
    public function findByName(string $name): ?array
    {
        return $this->findBy(['name' => $name]);
    }

    public function idByName(string $name): ?int
    {
        $id = $this->connection->scalar('SELECT `id` FROM `roles` WHERE `name` = :n', ['n' => $name]);

        return $id === null ? null : (int) $id;
    }

    /**
     * Rôle attribué par défaut à l'inscription.
     */
    public function defaultRoleId(): int
    {
        return $this->idByName('newcomer')
            ?? throw new \RuntimeException('Le rôle « newcomer » est absent. Exécutez les seeders.');
    }

    public function priority(int $roleId): int
    {
        return (int) $this->connection->scalar(
            'SELECT `priority` FROM `roles` WHERE `id` = :id',
            ['id' => $roleId],
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function allOrdered(): array
    {
        return $this->connection->select('SELECT * FROM `roles` ORDER BY `priority` DESC, `name`');
    }

    /**
     * Rôles de la matrice, du moins au plus élevé.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allForMatrix(): array
    {
        return $this->connection->select(
            'SELECT `id`, `name`, `display_name`, `level`, `is_staff`, `permissions_customised`
             FROM `roles` ORDER BY `level`, `priority` DESC, `name`'
        );
    }

    /**
     * Marque un rôle comme réglé à la main, ou le rend au code.
     *
     * Ce drapeau tranche la question « qui fait foi ? » : tant qu'il est à
     * zéro, le seeder réaligne le rôle sur ce que déclare le code ; à un, il le
     * laisse tel quel.
     */
    /**
     * Crée un rôle sur-mesure et le marque immédiatement comme personnalisé.
     *
     * Les rôles sur-mesure portent `permissions_customised = 1` dès la création :
     * le seeder ne les connaît pas et ne doit jamais les écraser.
     *
     * @return int Identifiant du rôle créé.
     */
    public function create(string $name, string $displayName, string $description, string $color, int $priority, int $level, bool $isStaff): int
    {
        $this->connection->execute(
            'INSERT INTO `roles`
                (`name`, `display_name`, `description`, `color`, `priority`, `level`, `is_staff`, `permissions_customised`)
             VALUES (:name, :display_name, :description, :color, :priority, :level, :is_staff, 1)',
            [
                'name' => $name,
                'display_name' => $displayName,
                'description' => $description,
                'color' => $color,
                'priority' => $priority,
                'level' => $level,
                'is_staff' => $isStaff ? 1 : 0,
            ],
        );

        return $this->connection->lastInsertId();
    }

    public function setCustomised(int $roleId, bool $customised): void
    {
        $this->connection->execute(
            'UPDATE `roles` SET `permissions_customised` = :flag WHERE `id` = :id',
            ['flag' => $customised ? 1 : 0, 'id' => $roleId],
        );
    }

    /**
     * Accorde un rôle secondaire, éventuellement temporaire.
     *
     * La table `user_roles` était lue par le calcul des permissions mais
     * écrite par aucune ligne de code : les rôles secondaires existaient sur le
     * papier et ne pouvaient être donnés qu'en base. Un second appel prolonge
     * ou met à jour l'échéance plutôt que d'empiler une seconde ligne.
     */
    public function grantSecondary(int $userId, int $roleId, int $grantedBy, ?string $expiresAt = null): void
    {
        $this->connection->execute(
            'INSERT INTO `user_roles` (`user_id`, `role_id`, `granted_by`, `expires_at`)
             VALUES (:u, :r, :g, :e)
             ON DUPLICATE KEY UPDATE `granted_by` = VALUES(`granted_by`), `expires_at` = VALUES(`expires_at`)',
            ['u' => $userId, 'r' => $roleId, 'g' => $grantedBy, 'e' => $expiresAt],
        );
    }

    /**
     * Retire un rôle secondaire.
     */
    public function revokeSecondary(int $userId, int $roleId): void
    {
        $this->connection->execute(
            'DELETE FROM `user_roles` WHERE `user_id` = :u AND `role_id` = :r',
            ['u' => $userId, 'r' => $roleId],
        );
    }

    /**
     * Rôles secondaires bruts, expirés compris.
     *
     * L'écran d'administration doit montrer une attribution périmée : elle
     * explique pourquoi quelqu'un a perdu un accès, ce qu'une liste filtrée
     * laisserait deviner.
     *
     * @return array<int, array<string, mixed>>
     */
    public function secondaryRolesRaw(int $userId): array
    {
        return $this->connection->select(
            'SELECT r.`id`, r.`name`, r.`display_name`, ur.`expires_at`,
                    (ur.`expires_at` IS NOT NULL AND ur.`expires_at` <= NOW()) AS `expired`
             FROM `roles` r
             JOIN `user_roles` ur ON ur.`role_id` = r.`id`
             WHERE ur.`user_id` = :u
             ORDER BY r.`priority` DESC',
            ['u' => $userId],
        );
    }
}
