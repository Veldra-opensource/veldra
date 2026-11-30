<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Offres de la boutique de dons.
 *
 * Chaque offre porte son propre avantage (points, freeleech, invitation,
 * badge, ou aucun pour un don pur) : la vente et l'attribution restent un
 * seul geste, jamais deux étapes qu'un membre pourrait découpler.
 */
final class DonationOfferRepository extends Repository
{
    protected string $table = 'donation_offers';

    /**
     * Offres actives, dans l'ordre d'affichage.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeOrdered(): array
    {
        return $this->connection->select(
            'SELECT * FROM `donation_offers` WHERE `is_active` = 1 ORDER BY `position`, `id`',
        );
    }

    /**
     * Toutes les offres, actives ou non — vue d'administration.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allOrdered(): array
    {
        return $this->connection->select(
            'SELECT * FROM `donation_offers` ORDER BY `position`, `id`',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function create(
        string $name,
        string $description,
        int $priceCents,
        bool $allowCustomAmount,
        string $rewardType,
        int $rewardValue,
        int $position,
    ): int {
        $this->connection->execute(
            'INSERT INTO `donation_offers`
                (`name`, `description`, `price_cents`, `allow_custom_amount`, `reward_type`, `reward_value`, `position`)
             VALUES (:name, :description, :price_cents, :allow_custom_amount, :reward_type, :reward_value, :position)',
            [
                'name' => $name,
                'description' => $description,
                'price_cents' => $priceCents,
                'allow_custom_amount' => $allowCustomAmount ? 1 : 0,
                'reward_type' => $rewardType,
                'reward_value' => $rewardValue,
                'position' => $position,
            ],
        );

        return $this->connection->lastInsertId();
    }

    public function save(
        int $id,
        string $name,
        string $description,
        int $priceCents,
        bool $allowCustomAmount,
        string $rewardType,
        int $rewardValue,
        int $position,
        bool $isActive,
    ): bool {
        return $this->connection->execute(
            'UPDATE `donation_offers`
             SET `name` = :name, `description` = :description, `price_cents` = :price_cents,
                 `allow_custom_amount` = :allow_custom_amount, `reward_type` = :reward_type,
                 `reward_value` = :reward_value, `position` = :position, `is_active` = :is_active
             WHERE `id` = :id',
            [
                'id' => $id,
                'name' => $name,
                'description' => $description,
                'price_cents' => $priceCents,
                'allow_custom_amount' => $allowCustomAmount ? 1 : 0,
                'reward_type' => $rewardType,
                'reward_value' => $rewardValue,
                'position' => $position,
                'is_active' => $isActive ? 1 : 0,
            ],
        ) > 0;
    }
}
