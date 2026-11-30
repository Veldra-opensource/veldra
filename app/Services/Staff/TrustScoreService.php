<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Models\User;
use AtlasTorrent\Repositories\AchievementRepository;
use AtlasTorrent\Repositories\HitAndRunRepository;
use AtlasTorrent\Repositories\ModuleBanRepository;
use AtlasTorrent\Repositories\TrustRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Repositories\WarningRepository;

/**
 * Confiance interne d'un membre (ANTI_ABUSE.md).
 *
 * Score de 0 à 1000, jamais affiché au membre. Il synthétise des agrégats —
 * jamais d'historique de navigation, conformément au Zero Log — pour donner
 * au staff une lecture rapide du dossier : un ancien membre au bon ratio
 * reçoit une tolérance que n'a pas un compte neuf, les sanctions la
 * réduisent. Les pondérations sont regroupées ici, modifiables en un seul
 * endroit.
 */
final class TrustScoreService
{
    /** Clamp du score final. */
    private const SCORE_MAX = 1000;

    /** Points de départ : un compte neuf et vierge n'est pas à zéro. */
    private const BASE = 100;

    /** Plafonds des facteurs positifs. */
    private const MAX_ANCIENNETE = 200;
    private const MAX_SEED = 200;
    private const MAX_REPUTATION = 150;
    private const MAX_BONUS = 100;
    private const MAX_CONTRIBUTION = 100;
    private const MAX_HR_CLEARS = 50;

    /** Pénalités. */
    private const PENALITE_RESTRICTION = 150;
    private const PENALITE_BAN_MODULE = 40;
    private const PENALITE_HR_PENDING = 30;
    private const PENALITE_HR_INFRACTION = 40;
    private const PENALITE_AVERTISSEMENT = [1 => 60, 2 => 100, 3 => 150];

    /**
     * Seuils de risque, du meilleur au pire. Les codes sont stables pour la
     * table ; les libellés sont ceux de l'interface.
     */
    private const RISK_LEVELS = [
        850 => ['code' => 'excellent', 'label' => 'Excellent'],
        700 => ['code' => 'good', 'label' => 'Bon'],
        500 => ['code' => 'medium', 'label' => 'Moyen'],
        300 => ['code' => 'low', 'label' => 'Fragile'],
        0 => ['code' => 'critical', 'label' => 'Critique'],
    ];

    public function __construct(
        private readonly UserRepository $users,
        private readonly WarningRepository $warnings,
        private readonly HitAndRunRepository $hitAndRuns,
        private readonly AchievementRepository $achievements,
        private readonly ModuleBanRepository $bans,
        private readonly TrustRepository $trust,
        private readonly Config $config,
    ) {
    }

    /**
     * Score complet d'un membre, calculé puis consigné.
     *
     * @return array<string, mixed>
     */
    public function forUser(int $userId): array
    {
        $detail = $this->compute($userId);
        $this->trust->save($userId, $detail);

        return $detail;
    }

    /**
     * Calcule le score à partir des agrégats du compte.
     *
     * Chaque facteur est borné : un très long passif ne peut pas à lui seul
     * saturer le score, un cumul de sanctions peut le ramener à zéro.
     *
     * @return array<string, mixed>
     */
    public function compute(int $userId): array
    {
        $user = $this->users->findById($userId);
        if ($user === null) {
            return $this->neutral();
        }

        $positif = 0;
        $negatif = 0;

        // --- Facteurs positifs -------------------------------------------------
        $anciennete = $user->seniorityDays();
        $positif += min(self::MAX_ANCIENNETE, $anciennete * 0.55);

        // Temps de seed : aider la communauté à faire vivre le catalogue.
        $heuresSeed = intdiv($user->seedtimeSeconds, 3600);
        $positif += min(self::MAX_SEED, $heuresSeed);

        // Le ratio rejoint la balance positive ou négative, sans jamais être
        // puni quand rien n'a encore circulé (ratio() vaut null).
        $ratio = $user->ratio();
        if ($ratio !== null) {
            if ($ratio >= 1.5) {
                $positif += 100;
            } elseif ($ratio >= 1.0) {
                $positif += 60;
            } elseif ($ratio >= 0.7) {
                $positif += 20;
            } elseif ($ratio >= 0.4) {
                $negatif += 20;
            } else {
                $negatif += 60;
            }
        }

        $positif += min(self::MAX_REPUTATION, $user->reputation * 1.5);
        $positif += min(self::MAX_BONUS, $this->achievements->bonusEarned($userId) * 0.02);
        $positif += min(self::MAX_HR_CLEARS, $this->achievements->hitAndRunsCleared($userId) * 2);

        $contribution = $this->achievements->publishedTorrents($userId) * 3
            + $this->achievements->forumTopics($userId)
            + $this->achievements->torrentComments($userId) * 0.5;
        $positif += min(self::MAX_CONTRIBUTION, $contribution);

        // --- Facteurs négatifs ------------------------------------------------
        foreach ($this->warnings->activeForUser($userId) as $avertissement) {
            $negatif += self::PENALITE_AVERTISSEMENT[(int) $avertissement['level']]
                ?? self::PENALITE_AVERTISSEMENT[2];
        }

        // Les obligations de seed en attente pèsent légèrement ; les
        // infractions expirées, lourdement.
        $hr = $this->hitAndRuns->statsForUser($userId);
        $decayDays = (int) $this->config->get('site.hr.sanctions.decay_days', 365);
        $infractionsRecentes = $this->hitAndRuns->countInfractionsForUser($userId, $decayDays);
        $negatif += min(90, (int) ($hr['pending'] ?? 0) * self::PENALITE_HR_PENDING);
        $negatif += min(120, $infractionsRecentes * self::PENALITE_HR_INFRACTION);

        $negatif += min(450, $user->restrictionLevel * self::PENALITE_RESTRICTION);
        $negatif += count($this->bans->forUser($userId)) * self::PENALITE_BAN_MODULE;

        $score = (int) round(max(0.0, min(self::SCORE_MAX, self::BASE + $positif - $negatif)));

        return [
            'score' => $score,
            'risk_level' => $this->riskLevel($score)['code'],
            'risk_label' => $this->riskLevel($score)['label'],
            'positive' => (int) round($positif),
            'negative' => (int) round($negatif),
            'factors' => [
                'anciennete' => $anciennete,
                'heures_seed' => $heuresSeed,
                'ratio' => $ratio,
                'reputation' => $user->reputation,
                'bonus_earned' => (int) $this->achievements->bonusEarned($userId),
                'hr_cleared' => $this->achievements->hitAndRunsCleared($userId),
                'warnings_active' => count($this->warnings->activeForUser($userId)),
                'hr_pending' => (int) ($hr['pending'] ?? 0),
                'hr_infractions' => $infractionsRecentes,
                'restriction_level' => $user->restrictionLevel,
                'module_bans' => count($this->bans->forUser($userId)),
            ],
        ];
    }

    /**
     * Score d'un compte qui n'existe plus : tout à zéro, niveau neutre.
     *
     * @return array<string, mixed>
     */
    private function neutral(): array
    {
        return [
            'score' => 0,
            'risk_level' => 'critical',
            'risk_label' => 'Critique',
            'positive' => 0,
            'negative' => 0,
            'factors' => [],
        ];
    }

    /**
     * Niveau de risque associé à un score.
     *
     * @return array{code: string, label: string}
     */
    private function riskLevel(int $score): array
    {
        foreach (self::RISK_LEVELS as $seuil => $niveau) {
            if ($score >= $seuil) {
                return $niveau;
            }
        }

        return self::RISK_LEVELS[0];
    }
}
