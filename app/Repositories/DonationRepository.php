<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Dons réels, quel que soit le moyen.
 *
 * Une ligne par tentative de don : `pending` dès la création, `completed`
 * quand l'avantage a été accordé (webhook Stripe pour la carte, validation du
 * staff pour crypto/virement), `rejected` si le staff refuse une preuve
 * insuffisante, `cancelled` si le membre abandonne un paiement carte.
 */
final class DonationRepository extends Repository
{
    protected string $table = 'donations';

    public const STATUS_PENDING = 'pending';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    public const METHOD_CARD = 'card';
    public const METHOD_CRYPTO = 'crypto';
    public const METHOD_BANK = 'bank';

    /**
     * @return array<string, mixed>
     */
    public function create(
        int $userId,
        ?int $offerId,
        int $amountCents,
        string $method,
        ?string $reference = null,
        ?string $stripeSessionId = null,
    ): int {
        $this->connection->execute(
            'INSERT INTO `donations`
                (`user_id`, `offer_id`, `amount_cents`, `method`, `reference`, `stripe_session_id`)
             VALUES (:user_id, :offer_id, :amount_cents, :method, :reference, :stripe_session_id)',
            [
                'user_id' => $userId,
                'offer_id' => $offerId,
                'amount_cents' => $amountCents,
                'method' => $method,
                'reference' => $reference,
                'stripe_session_id' => $stripeSessionId,
            ],
        );

        return $this->connection->lastInsertId();
    }

    /**
     * Relie un don à sa session Stripe, une fois celle-ci créée.
     *
     * En deux temps plutôt qu'un : la session Stripe porte l'identifiant du
     * don (`client_reference_id`), pas l'inverse — le don doit donc exister
     * avant que la session ne soit demandée.
     */
    public function attachStripeSession(int $id, string $sessionId): bool
    {
        return $this->connection->execute(
            'UPDATE `donations` SET `stripe_session_id` = :session WHERE `id` = :id',
            ['id' => $id, 'session' => $sessionId],
        ) > 0;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByStripeSession(string $sessionId): ?array
    {
        return $this->connection->selectOne(
            'SELECT * FROM `donations` WHERE `stripe_session_id` = :id LIMIT 1',
            ['id' => $sessionId],
        );
    }

    /**
     * File d'attente du staff : dons crypto/virement en attente de preuve.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pendingManual(int $limit, int $offset): array
    {
        return $this->connection->select(
            'SELECT d.*, u.`username`, o.`name` AS `offer_name`
             FROM `donations` d
             JOIN `users` u ON u.`id` = d.`user_id`
             LEFT JOIN `donation_offers` o ON o.`id` = d.`offer_id`
             WHERE d.`status` = :status AND d.`method` IN (:crypto, :bank)
             ORDER BY d.`created_at` ASC
             LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            ['status' => self::STATUS_PENDING, 'crypto' => self::METHOD_CRYPTO, 'bank' => self::METHOD_BANK],
        );
    }

    public function countPendingManual(): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `donations` WHERE `status` = :status AND `method` IN (:crypto, :bank)',
            ['status' => self::STATUS_PENDING, 'crypto' => self::METHOD_CRYPTO, 'bank' => self::METHOD_BANK],
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForUser(int $userId, int $limit, int $offset): array
    {
        return $this->connection->select(
            'SELECT d.*, o.`name` AS `offer_name`
             FROM `donations` d
             LEFT JOIN `donation_offers` o ON o.`id` = d.`offer_id`
             WHERE d.`user_id` = :user_id
             ORDER BY d.`created_at` DESC
             LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            ['user_id' => $userId],
        );
    }

    /**
     * Cumul des dons validés d'un membre, en centimes.
     *
     * Seuls les dons `completed` comptent : un don déclaré mais jamais reçu
     * (crypto annoncée puis non envoyée) ne doit pas décerner de palier.
     */
    public function lifetimeTotalFor(int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COALESCE(SUM(`amount_cents`), 0) FROM `donations`
             WHERE `user_id` = :user_id AND `status` = :status',
            ['user_id' => $userId, 'status' => self::STATUS_COMPLETED],
        );
    }

    /** Total collecté depuis toujours, en centimes. */
    public function totalCollected(): int
    {
        return (int) $this->connection->scalar(
            'SELECT COALESCE(SUM(`amount_cents`), 0) FROM `donations` WHERE `status` = :status',
            ['status' => self::STATUS_COMPLETED],
        );
    }

    /**
     * Total collecté depuis une date, en centimes — sert à l'objectif du mois.
     */
    public function collectedSince(string $since): int
    {
        return (int) $this->connection->scalar(
            'SELECT COALESCE(SUM(`amount_cents`), 0) FROM `donations`
             WHERE `status` = :status AND `created_at` >= :since',
            ['status' => self::STATUS_COMPLETED, 'since' => $since],
        );
    }

    /**
     * Répartition du collecté par moyen de paiement.
     *
     * @return array<int, array<string, mixed>>
     */
    public function collectedByMethod(): array
    {
        return $this->connection->select(
            'SELECT `method`, COUNT(*) AS `count`, COALESCE(SUM(`amount_cents`), 0) AS `total`
             FROM `donations`
             WHERE `status` = :status
             GROUP BY `method`
             ORDER BY `total` DESC',
            ['status' => self::STATUS_COMPLETED],
        );
    }

    /**
     * Collecté par mois sur les douze derniers mois.
     *
     * @return array<int, array<string, mixed>>
     */
    public function collectedByMonth(): array
    {
        return $this->connection->select(
            'SELECT DATE_FORMAT(`created_at`, \'%Y-%m\') AS `mois`,
                    COALESCE(SUM(`amount_cents`), 0) AS `total`
             FROM `donations`
             WHERE `status` = :status AND `created_at` > (NOW() - INTERVAL 12 MONTH)
             GROUP BY `mois`
             ORDER BY `mois`',
            ['status' => self::STATUS_COMPLETED],
        );
    }

    /** Nombre de membres distincts ayant au moins un don validé. */
    public function donorCount(): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(DISTINCT `user_id`) FROM `donations` WHERE `status` = :status',
            ['status' => self::STATUS_COMPLETED],
        );
    }

    /**
     * Marque un don complété. Idempotent : sans effet si déjà tranché — un
     * webhook Stripe peut être rejoué, une validation ne doit pas s'appliquer
     * deux fois.
     */
    public function markCompleted(int $id): bool
    {
        return $this->connection->execute(
            'UPDATE `donations`
             SET `status` = :completed, `reward_applied_at` = NOW()
             WHERE `id` = :id AND `status` = :pending',
            ['id' => $id, 'completed' => self::STATUS_COMPLETED, 'pending' => self::STATUS_PENDING],
        ) > 0;
    }

    public function markValidated(int $id, int $staffId): bool
    {
        return $this->connection->execute(
            'UPDATE `donations`
             SET `status` = :completed, `reward_applied_at` = NOW(), `validated_by` = :staff, `validated_at` = NOW()
             WHERE `id` = :id AND `status` = :pending',
            [
                'id' => $id,
                'completed' => self::STATUS_COMPLETED,
                'pending' => self::STATUS_PENDING,
                'staff' => $staffId,
            ],
        ) > 0;
    }

    public function markRejected(int $id, int $staffId, string $reason): bool
    {
        return $this->connection->execute(
            'UPDATE `donations`
             SET `status` = :rejected, `validated_by` = :staff, `validated_at` = NOW(), `rejection_reason` = :reason
             WHERE `id` = :id AND `status` = :pending',
            [
                'id' => $id,
                'rejected' => self::STATUS_REJECTED,
                'pending' => self::STATUS_PENDING,
                'staff' => $staffId,
                'reason' => $reason,
            ],
        ) > 0;
    }

    public function markCancelled(int $id): bool
    {
        return $this->connection->execute(
            'UPDATE `donations` SET `status` = :cancelled WHERE `id` = :id AND `status` = :pending',
            ['id' => $id, 'cancelled' => self::STATUS_CANCELLED, 'pending' => self::STATUS_PENDING],
        ) > 0;
    }
}
