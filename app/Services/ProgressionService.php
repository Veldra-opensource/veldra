<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Repositories\ForumPostRepository;
use AtlasTorrent\Repositories\UserRepository;

/**
 * Progression : expérience et niveau.
 *
 * L'expérience se *recalcule* depuis les compteurs réels à chaque synchronisation
 * (seed, upload, ancienneté, participation au forum) plutôt que de s'ajouter :
 * rejouer le calcul est donc idempotent, et une régularisation par le staff ne
 * peut pas être noyée. Le niveau dérive de l'expérience cumulée par une courbe
 * quadratique.
 *
 * Les paliers de progression affichés sur le tableau de bord vivent ici (et non
 * plus recopiés) pour que le nombre ne puisse pas diverger entre les pages.
 */
final class ProgressionService
{
    /** Points d'expérience par heure de seed. */
    private const XP_PER_SEED_HOUR = 1;

    /** Points d'expérience par giga-octet partagé. */
    private const XP_PER_UPLOAD_GB = 10;

    /** Points d'expérience par jour d'ancienneté. */
    private const XP_PER_SENIORITY_DAY = 2;

    /** Points d'expérience par message publié sur le forum. */
    private const XP_PER_FORUM_POST = 2;

    private const GIGABYTE = 1024 * 1024 * 1024;

    public function __construct(
        private readonly UserRepository $users,
        private readonly ForumPostRepository $posts,
    ) {
    }

    /**
     * Expérience cumulée requise pour atteindre un niveau.
     *
     * Progression quadratique : chaque niveau demande davantage que le
     * précédent, ce qui garde la montée intéressante dans la durée.
     */
    public function experienceForLevel(int $level): int
    {
        $level = max(1, $level);

        return 100 * ($level - 1) * $level;
    }

    /**
     * Niveau atteint pour une expérience cumulée.
     *
     * Inverse de `experienceForLevel` : le niveau est le plus grand palier dont
     * l'expérience est inférieure ou égale à celle du membre.
     */
    public function levelForExperience(int $experience): int
    {
        $experience = max(0, $experience);
        $level = (int) floor((1.0 + sqrt(1.0 + $experience / 25.0)) / 2.0);

        return max(1, $level);
    }

    /**
     * Recalcule l'expérience et le niveau d'un membre depuis ses compteurs.
     *
     * @return array{experience: int, level: int}
     */
    public function evaluate(int $userId): array
    {
        $user = $this->users->findById($userId);

        if ($user === null) {
            return ['experience' => 0, 'level' => 1];
        }

        $experience = (int) floor(
            intdiv($user->seedtimeSeconds, 3600) * self::XP_PER_SEED_HOUR
            + intdiv($user->uploaded, self::GIGABYTE) * self::XP_PER_UPLOAD_GB
            + $user->seniorityDays() * self::XP_PER_SENIORITY_DAY
            + $this->posts->countByAuthor($userId) * self::XP_PER_FORUM_POST,
        );

        $level = $this->levelForExperience($experience);

        $this->users->setProgress($userId, $experience, $level);

        return ['experience' => $experience, 'level' => $level];
    }
}
