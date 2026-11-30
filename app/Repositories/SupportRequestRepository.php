<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Demandes d'aide à la connexion.
 */
final class SupportRequestRepository extends Repository
{
    protected string $table = 'support_requests';

    public function open(string $username, string $email, ?string $lastSeen, ?string $message): int
    {
        $this->connection->execute(
            'INSERT INTO `support_requests` (`username`, `contact_email`, `last_seen`, `message`)
             VALUES (:username, :email, :last_seen, :message)',
            [
                'username' => $username,
                'email' => $email,
                'last_seen' => $lastSeen,
                'message' => $message,
            ],
        );

        return $this->connection->lastInsertId();
    }

    /**
     * Demandes en attente, la plus ancienne d'abord.
     *
     * Quelqu'un qui ne peut plus entrer attend devant la porte : le premier
     * arrivé passe en premier.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pending(): array
    {
        return $this->connection->select(
            'SELECT * FROM `support_requests`
             WHERE `status` = \'open\'
             ORDER BY `created_at` ASC, `id` ASC
             LIMIT 100'
        );
    }

    /**
     * Demandes déjà traitées, pour mémoire.
     *
     * @return array<int, array<string, mixed>>
     */
    public function handled(int $limit = 30): array
    {
        return $this->connection->select(
            'SELECT s.*, u.`username` AS `handler`
             FROM `support_requests` s
             LEFT JOIN `users` u ON u.`id` = s.`handled_by`
             WHERE s.`status` <> \'open\'
             ORDER BY s.`handled_at` DESC, s.`id` DESC
             LIMIT ' . max(1, $limit)
        );
    }

    public function openCount(): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `support_requests` WHERE `status` = \'open\''
        );
    }

    /**
     * Clôt une demande et efface l'adresse de contact.
     *
     * L'adresse n'avait qu'un usage : permettre la réponse. Une fois la
     * demande close, la conserver serait garder une donnée personnelle sans
     * raison — ce que la politique du site interdit.
     */
    public function close(int $id, int $staffId, string $status): bool
    {
        return $this->connection->execute(
            'UPDATE `support_requests`
             SET `status` = :status, `handled_by` = :staff, `handled_at` = NOW(), `contact_email` = \'\'
             WHERE `id` = :id AND `status` = \'open\'',
            ['status' => $status, 'staff' => $staffId, 'id' => $id],
        ) > 0;
    }

    /**
     * Nombre de demandes ouvertes récentes pour un pseudo.
     *
     * Empêche qu'un même compte soit noyé sous les demandes, par lui-même ou
     * par un tiers qui voudrait saturer la file du staff.
     */
    public function recentForUsername(string $username, int $hours = 24): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `support_requests`
             WHERE `username` = :username AND `created_at` > (NOW() - INTERVAL :hours HOUR)',
            ['username' => $username, 'hours' => $hours],
        );
    }
}
