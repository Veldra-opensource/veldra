<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Repositories\HitAndRunRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Repositories\UserRestrictionRepository;

/**
 * Redescente automatique des restrictions posées par les Hit & Run.
 *
 * Une infraction n'est comptée que pendant `site.hr.sanctions.decay_days`
 * jours. Quand elle sort de la fenêtre, le niveau mérité baisse et le compte
 * redescend d'autant — jamais en dessous d'une restriction posée par le staff,
 * qui reste manuelle. La même règle sert à afficher au membre quand il
 * retrouvera le palier d'avant, puis un compte normal.
 */
final class RestrictionDecayService
{
    /** Niveau à partir duquel le téléchargement est bloqué (User::canDownload()). */
    private const LEVEL_NO_DOWNLOAD = 3;

    public function __construct(
        private readonly HitAndRunService $hitAndRuns,
        private readonly HitAndRunRepository $infractions,
        private readonly UserRepository $users,
        private readonly UserRestrictionRepository $staffRestrictions,
        private readonly TrackerClient $tracker,
        private readonly NotificationService $notifications,
    ) {
    }

    /**
     * Abaisse les comptes dont les infractions ont vieilli.
     */
    public function relax(): string
    {
        $abaisses = 0;

        foreach ($this->users->restrictedLevels() as $userId => $niveau) {
            if ($this->staffRestrictions->hasActiveStaffRestriction($userId)) {
                continue;
            }

            $merite = $this->hitAndRuns->restrictionLevelForCount(
                count($this->infractions->recentInfractionDeadlines($userId, $this->hitAndRuns->infractionDecayDays())),
            );

            if ($merite >= $niveau) {
                continue;
            }

            $this->users->setRestrictionLevel($userId, $merite);
            $abaisses++;

            if ($niveau >= self::LEVEL_NO_DOWNLOAD && $merite < self::LEVEL_NO_DOWNLOAD) {
                $this->tracker->restrictDownload($userId, true);
            }

            $this->notifications->notify(
                $userId,
                'restriction',
                $merite === 0
                    ? 'Vos infractions sont oubliées : votre compte redevient normal'
                    : sprintf('Votre restriction redescend au niveau %d', $merite),
                '/parametres/hit-and-run',
            );
        }

        return sprintf('%d compte(s) redescendu(s)', $abaisses);
    }

    /**
     * Quand le membre retrouvera le palier d'avant, puis un compte normal.
     *
     * Null si le niveau ne redescend pas seul (restriction du staff) ;
     * `pending` si la redescente est due au prochain passage de la tâche.
     *
     * @return array{staff: bool, pending: bool, next_at: ?int, next_level: ?int, normal_at: ?int}
     */
    public function scheduleFor(int $userId, int $niveau): array
    {
        $vide = ['staff' => false, 'pending' => false, 'next_at' => null, 'next_level' => null, 'normal_at' => null];

        if ($niveau === 0) {
            return $vide;
        }

        if ($this->staffRestrictions->hasActiveStaffRestriction($userId)) {
            return ['staff' => true] + $vide;
        }

        $echeances = array_map('strtotime', $this->infractions->recentInfractionDeadlines($userId, $this->hitAndRuns->infractionDecayDays()));

        return self::plan(
            $echeances,
            $this->hitAndRuns->restrictionSteps(),
            $niveau,
            $this->hitAndRuns->infractionDecayDays() * 86400,
        );
    }

    /**
     * Calcul pur du calendrier de redescente.
     *
     * Chaque infraction est oubliée `$fenetre` secondes après son échéance :
     * le niveau tient tant qu'il reste assez d'infractions récentes, et baisse
     * quand la n-ième plus récente sort de la fenêtre (n = seuil du palier).
     *
     * @param list<int> $echeances Échéances encore comptées, de la plus récente à la plus ancienne.
     * @param array<int, int> $paliers Seuil d'infractions → niveau, croissant.
     * @return array{staff: bool, pending: bool, next_at: ?int, next_level: ?int, normal_at: ?int}
     */
    public static function plan(array $echeances, array $paliers, int $niveau, int $fenetre): array
    {
        $merite = 0;

        foreach ($paliers as $seuil => $palier) {
            if (count($echeances) >= $seuil) {
                $merite = $palier;
            }
        }

        if ($merite < $niveau) {
            return ['staff' => false, 'pending' => true, 'next_at' => null, 'next_level' => null, 'normal_at' => null];
        }

        $seuilActuel = 0;
        $niveauPrecedent = 0;

        foreach ($paliers as $seuil => $palier) {
            if ($palier >= $niveau) {
                $seuilActuel = $seuil;
                break;
            }

            $niveauPrecedent = $palier;
        }

        $quand = static fn (int $rang): ?int => isset($echeances[$rang - 1]) ? $echeances[$rang - 1] + $fenetre : null;

        return [
            'staff' => false,
            'pending' => false,
            'next_at' => $quand($seuilActuel),
            'next_level' => $niveauPrecedent,
            'normal_at' => $quand((int) array_key_first($paliers)),
        ];
    }
}
