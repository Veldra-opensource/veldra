<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Community;

use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\BadgeService;
use AtlasTorrent\Services\BonusService;

/**
 * Page des récompenses d'un membre : badges obtenus, catalogue des badges et
 * compteurs associés (réputation, points bonus, niveau).
 *
 * Lecture seule : les badges s'attribuent via BadgeService à la suite des
 * événements, jamais depuis une page.
 */
final class RewardsService
{
    public function __construct(
        private readonly BadgeService $badges,
        private readonly BonusService $bonus,
        private readonly UserRepository $users,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function forUser(int $userId): array
    {
        $user = $this->users->findById($userId);

        // Les deux listes sortent du même catalogue : la page les affiche avec
        // le même gabarit, elles doivent donc avoir la même forme. Les tirer de
        // deux requêtes différentes revenait à donner à ce gabarit des lignes
        // dépourvues des clés qu'il attend.
        $catalog = $this->badges->catalog($userId);

        return [
            'level' => $user?->level,
            'experience' => $user?->experience,
            'reputation' => $user?->reputation,
            'bonusPoints' => $user?->bonusPoints,
            'bonus' => $this->bonus->summaryFor($userId),
            'bonusRate' => $this->bonus->pointsPerGigabyte(),
            'owned' => array_values(array_filter(
                $catalog,
                static fn (array $badge): bool => (bool) $badge['owned'],
            )),
            'catalog' => $catalog,
        ];
    }
}
