<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

/**
 * Récompenses déclenchées par l'activité : badges et promotion.
 *
 * Point d'entrée unique pour « quelque chose a changé chez ce membre, vois ce
 * qu'il a gagné ». Réunir les deux ici évite que chaque appelant ait à penser
 * aux badges *et* au rôle.
 */
final class RewardService
{
    public function __construct(
        private readonly BadgeService $badges,
        private readonly PromotionService $promotions,
    ) {
    }

    /**
     * À appeler après tout mouvement de réputation.
     */
    public function onReputationChanged(int $userId): void
    {
        $this->badges->evaluate($userId);
        $this->promotions->evaluate($userId);
    }

    /**
     * À appeler après une publication sur le forum.
     */
    public function onForumActivity(int $userId): void
    {
        $this->badges->evaluate($userId);
    }

    /**
     * À appeler après une synchronisation des compteurs de partage.
     *
     * Le temps de seed alimente des badges (Seed Master) : la réévaluation ne
     * peut pas attendre un mouvement de réputation, qui n'arriverait peut-être
     * jamais.
     */
    public function onProgressChanged(int $userId): void
    {
        $this->badges->evaluate($userId);
        $this->promotions->evaluate($userId);
    }
}
