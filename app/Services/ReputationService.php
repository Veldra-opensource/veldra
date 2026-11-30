<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Repositories\ReputationRepository;
use AtlasTorrent\Repositories\UserRepository;

/**
 * Réputation du forum.
 *
 * Tout mouvement passe par ici et laisse une trace dans le registre : le score
 * affiché n'est qu'un cache, toujours recalculable. C'est ce qui permet de
 * reprendre des points quand ce qui les justifiait disparaît — un message
 * supprimé, par exemple.
 *
 * Deux garde-fous (ANTI_ABUSE.md) :
 *  - on ne se récompense jamais soi-même ;
 *  - un même membre ne peut accorder qu'un nombre limité de points par jour à
 *    un autre, pour qu'un binôme ne puisse pas se gonfler mutuellement.
 */
final class ReputationService
{
    /** Objet des mouvements du forum. */
    public const SUBJECT_POST = 'forum_post';

    /** Motif d'un mouvement issu d'une réaction. */
    public const REASON_REACTION = 'forum.reaction';

    /** Motif d'un message désigné comme solution. */
    public const REASON_SOLUTION = 'forum.solution';

    /**
     * Points d'une meilleure réponse.
     *
     * Nettement plus qu'une réaction : résoudre le problème de quelqu'un a plus
     * de valeur pour la communauté qu'une approbation.
     */
    private const SOLUTION_POINTS = 5;

    /**
     * Poids par réaction.
     *
     * « Utile » vaut davantage : elle signale un message qui a résolu un
     * problème, ce qui a plus de valeur pour la communauté qu'une approbation.
     */
    private const WEIGHTS = [
        'like' => 1,
        'thanks' => 1,
        'helpful' => 2,
    ];

    private ?RewardService $rewards = null;

    public function __construct(
        private readonly ReputationRepository $events,
        private readonly UserRepository $users,
        private readonly Config $config,
    ) {
    }

    /**
     * Points rapportés par une réaction.
     */
    public function weightOf(string $reaction): int
    {
        return self::WEIGHTS[$reaction] ?? 1;
    }

    /**
     * Accorde la réputation d'une réaction à l'auteur d'un message.
     *
     * @return bool true si des points ont été accordés.
     */
    public function awardReaction(int $authorId, int $actorId, int $postId, string $reaction): bool
    {
        if ($authorId === $actorId) {
            return false;
        }

        $delta = $this->weightOf($reaction);

        if (!$this->withinDailyAllowance($actorId, $authorId, $delta)) {
            // Le plafond atteint ne bloque pas la réaction elle-même : elle
            // reste posée et visible, seul le gain de réputation est suspendu.
            return false;
        }

        $created = $this->events->record(
            $authorId,
            $actorId,
            $delta,
            self::REASON_REACTION,
            self::SUBJECT_POST,
            $postId,
        );

        if ($created) {
            $this->refresh($authorId);
        }

        return $created;
    }

    /**
     * Reprend la réputation d'une réaction retirée.
     */
    public function revokeReaction(int $authorId, int $actorId, int $postId): void
    {
        $this->events->revoke($authorId, $actorId, self::REASON_REACTION, self::SUBJECT_POST, $postId);
        $this->refresh($authorId);
    }

    /**
     * Récompense l'auteur du message retenu comme solution.
     *
     * Le plafond quotidien ne s'applique pas : la distinction est unique par
     * sujet et décidée par l'auteur de la question, pas par un tiers complaisant.
     */
    public function awardSolution(int $authorId, int $actorId, int $postId): bool
    {
        if ($authorId === $actorId) {
            return false;
        }

        $created = $this->events->record(
            $authorId,
            $actorId,
            self::SOLUTION_POINTS,
            self::REASON_SOLUTION,
            self::SUBJECT_POST,
            $postId,
        );

        if ($created) {
            $this->refresh($authorId);
        }

        return $created;
    }

    /**
     * Retire la distinction de solution et ses points.
     */
    public function revokeSolution(int $authorId, int $actorId, int $postId): void
    {
        $this->events->revoke($authorId, $actorId, self::REASON_SOLUTION, self::SUBJECT_POST, $postId);
        $this->refresh($authorId);
    }

    /**
     * Reprend tous les points liés à un message qui disparaît.
     *
     * Sans cela, supprimer un message laisserait à son auteur des points que
     * plus rien ne justifie, et le score deviendrait impossible à recalculer.
     */
    public function forgetPost(int $postId): void
    {
        $beneficiaires = $this->events->beneficiariesOfSubject(self::SUBJECT_POST, $postId);

        $this->events->revokeForSubject(self::SUBJECT_POST, $postId);

        foreach ($beneficiaires as $userId) {
            $this->refresh($userId);
        }
    }

    /**
     * Réaligne le score affiché sur le registre, puis réévalue ce qui en dépend.
     *
     * Badges et promotion sont recalculés ici plutôt qu'à chaque affichage :
     * un score ne bouge qu'au moment d'un mouvement, il est donc inutile de
     * vérifier les paliers à chaque page.
     */
    public function refresh(int $userId): int
    {
        $total = $this->events->totalFor($userId);
        $this->users->setReputation($userId, $total);

        $this->rewards?->onReputationChanged($userId);

        return $total;
    }

    /**
     * Branche l'attribution des récompenses.
     *
     * Injecté après construction pour éviter un cycle : RewardService a besoin
     * de la réputation, et la réputation déclenche les récompenses.
     */
    public function withRewards(RewardService $rewards): void
    {
        $this->rewards = $rewards;
    }

    /**
     * Détail du score, pour l'expliquer sur un profil.
     *
     * @return array{total: int, breakdown: array<int, array{reason: string, total: int, count: int}>}
     */
    public function summaryFor(int $userId): array
    {
        return [
            'total' => $this->events->totalFor($userId),
            'breakdown' => $this->events->breakdownFor($userId),
        ];
    }

    /**
     * Vérifie qu'un membre n'a pas déjà épuisé ce qu'il peut accorder à un
     * autre sur la journée glissante.
     */
    private function withinDailyAllowance(int $actorId, int $userId, int $delta): bool
    {
        $allowance = $this->dailyAllowance();

        if ($allowance <= 0) {
            return true;
        }

        $since = date('Y-m-d H:i:s', time() - 86400);

        return $this->events->grantedSince($actorId, $userId, $since) + $delta <= $allowance;
    }

    private function dailyAllowance(): int
    {
        return (int) $this->config->get('site.forum.reputation_daily_allowance', 10);
    }
}
