<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Invitations émises par les membres.
 *
 * Une invitation est utilisable tant qu'elle n'a été ni consommée, ni révoquée,
 * ni expirée. Ces trois conditions sont écrites une seule fois, dans
 * `usableClause()` : les répartir entre les requêtes reviendrait à les laisser
 * diverger, et une invitation acceptée deux fois est une brèche.
 */
final class InvitationRepository extends Repository
{
    protected string $table = 'invitations';

    /** Conditions d'une invitation encore utilisable. */
    private const USABLE = '`used_at` IS NULL AND `revoked_at` IS NULL
        AND (`expires_at` IS NULL OR `expires_at` > NOW())';

    public function create(string $code, int $creatorId, ?string $note, ?string $expiresAt, bool $usesCredit): int
    {
        $this->connection->execute(
            'INSERT INTO `invitations` (`code`, `created_by`, `note`, `expires_at`, `uses_credit`)
             VALUES (:code, :creator, :note, :expires, :uses_credit)',
            [
                'code' => $code,
                'creator' => $creatorId,
                'note' => $note,
                'expires' => $expiresAt,
                'uses_credit' => (int) $usesCredit,
            ],
        );

        return $this->connection->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findUsable(string $code): ?array
    {
        return $this->connection->selectOne(
            'SELECT * FROM `invitations` WHERE `code` = :code AND ' . self::USABLE . ' LIMIT 1',
            ['code' => $code],
        );
    }

    /**
     * Consomme une invitation, si elle est toujours utilisable.
     *
     * La condition est répétée dans l'UPDATE et non seulement vérifiée avant :
     * entre la lecture et l'écriture, deux inscriptions simultanées pourraient
     * passer le même contrôle. Ici, la seconde ne modifie aucune ligne.
     *
     * @return bool false si l'invitation a été consommée entre-temps.
     */
    public function consume(int $invitationId, int $userId): bool
    {
        return $this->connection->execute(
            'UPDATE `invitations`
             SET `used_by` = :user, `used_at` = NOW()
             WHERE `id` = :id AND ' . self::USABLE,
            ['user' => $userId, 'id' => $invitationId],
        ) > 0;
    }

    /** Returns whether the revoked invitation used credit, or null if it could not be revoked. */
    public function revoke(int $invitationId, int $ownerId): ?bool
    {
        $params = ['id' => $invitationId, 'owner' => $ownerId];
        $revoked = $this->connection->execute(
            'UPDATE `invitations`
             SET `revoked_at` = NOW()
             WHERE `id` = :id AND `created_by` = :owner AND ' . self::USABLE,
            $params,
        ) > 0;

        return $revoked ? (bool) $this->connection->scalar(
            'SELECT `uses_credit` FROM `invitations` WHERE `id` = :id AND `created_by` = :owner',
            $params,
        ) : null;
    }

    /**
     * Invitations d'un membre, la plus récente en premier.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forCreator(int $userId): array
    {
        return $this->connection->select(
            'SELECT i.*, u.`username` AS `used_by_name`
             FROM `invitations` i
             LEFT JOIN `users` u ON u.`id` = i.`used_by`
             WHERE i.`created_by` = :user
             ORDER BY i.`created_at` DESC, i.`id` DESC
             LIMIT 50',
            ['user' => $userId],
        );
    }

    /**

    /**
     * Vue d'ensemble pour l'administration.
     *
     * @return array{sent: int, pending: int, used: int}
     */
    public function stats(): array
    {
        $row = $this->connection->selectOne(
            'SELECT COUNT(*) AS `sent`,
                    SUM(`used_at` IS NOT NULL) AS `used`,
                    SUM(' . self::USABLE . ') AS `pending`
             FROM `invitations`'
        );

        return [
            'sent' => (int) ($row['sent'] ?? 0),
            'pending' => (int) ($row['pending'] ?? 0),
            'used' => (int) ($row['used'] ?? 0),
        ];
    }
}
