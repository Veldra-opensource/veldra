<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Donation;

use AtlasTorrent\Repositories\DonationOfferRepository;

/**
 * Gestion des offres de la boutique de dons, côté administration.
 */
final class DonationOfferService
{
    public const REWARD_TYPES = ['bonus_points', 'freeleech_days', 'invite', 'badge', 'none'];

    public function __construct(
        private readonly DonationOfferRepository $offers,
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function allOrdered(): array
    {
        return $this->offers->allOrdered();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->offers->find($id);
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function create(
        string $name,
        string $description,
        int $priceCents,
        bool $allowCustomAmount,
        string $rewardType,
        int $rewardValue,
    ): array {
        $erreur = $this->valider($name, $priceCents, $rewardType);

        if ($erreur !== null) {
            return ['ok' => false, 'message' => $erreur];
        }

        $position = count($this->offers->allOrdered());
        $this->offers->create($name, $description, $priceCents, $allowCustomAmount, $rewardType, $rewardValue, $position);

        return ['ok' => true, 'message' => 'Offre créée.'];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function update(
        int $id,
        string $name,
        string $description,
        int $priceCents,
        bool $allowCustomAmount,
        string $rewardType,
        int $rewardValue,
        int $position,
        bool $isActive,
    ): array {
        $erreur = $this->valider($name, $priceCents, $rewardType);

        if ($erreur !== null) {
            return ['ok' => false, 'message' => $erreur];
        }

        if (!$this->offers->save($id, $name, $description, $priceCents, $allowCustomAmount, $rewardType, $rewardValue, $position, $isActive)) {
            return ['ok' => false, 'message' => 'Offre introuvable.'];
        }

        return ['ok' => true, 'message' => 'Offre mise à jour.'];
    }

    public function delete(int $id): bool
    {
        return $this->offers->delete($id) > 0;
    }

    private function valider(string $name, int $priceCents, string $rewardType): ?string
    {
        if (trim($name) === '') {
            return 'Le nom de l’offre est obligatoire.';
        }

        if ($priceCents <= 0) {
            return 'Le prix doit être supérieur à zéro.';
        }

        if (!in_array($rewardType, self::REWARD_TYPES, true)) {
            return 'Type d’avantage inconnu.';
        }

        return null;
    }
}
